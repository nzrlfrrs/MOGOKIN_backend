<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\MitraCommissionInvoice;
use App\Services\CommissionBillingService;
use App\Services\FcmService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class CommissionController extends Controller
{
    public function __construct(
        protected CommissionBillingService $billingService,
        protected FcmService $fcmService,
    ) {}

    public function index(Request $request): Response
    {
        $rawStatus = $request->query('status');
        $rawPeriod = $request->query('period');
        $rawSearch = $request->query('search');

        $status = is_string($rawStatus) ? trim($rawStatus) : '';
        $period = is_string($rawPeriod) ? trim($rawPeriod) : '';
        $search = is_string($rawSearch) ? trim($rawSearch) : '';

        $query = MitraCommissionInvoice::with(['mitra', 'verifier'])
            ->orderByDesc('period_month')
            ->orderByDesc('id');

        if ($status !== '' && array_key_exists($status, MitraCommissionInvoice::STATUS_LABELS)) {
            $query->where('status', $status);
        }

        if ($period !== '' && preg_match('/^\d{4}-\d{2}$/', $period)) {
            $query->where('period_month', $period);
        } else {
            $period = '';
        }

        if ($search !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->whereHas('mitra', function ($q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                    ->orWhere('email', $like, "%{$search}%")
                    ->orWhere('workshop_name', $like, "%{$search}%");
            });
        }

        $invoices = $query->paginate(15)->withQueryString()->through(function (MitraCommissionInvoice $inv) {
            return [
                'id' => $inv->id,
                'period_month' => $inv->period_month,
                'period_label' => $inv->periodLabel(),
                'total_orders' => (int) $inv->total_orders,
                'total_revenue' => (float) $inv->total_revenue,
                'commission_amount' => (float) $inv->commission_amount,
                'due_date' => $inv->due_date?->format('d M Y') ?? '-',
                'status' => $inv->status,
                'status_label' => $inv->statusLabel(),
                'has_payment_proof' => ! empty($inv->payment_proof),
                'proof_url' => ! empty($inv->payment_proof) ? route('admin.komisi.proof', $inv->id, false) : null,
                'proof_uploaded_at' => $inv->proof_uploaded_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i'),
                'paid_at' => $inv->paid_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i'),
                'rejection_note' => $inv->rejection_note,
                'verifier_name' => $inv->verifier?->name,
                'mitra' => [
                    'id' => $inv->mitra?->id,
                    'name' => $inv->mitra?->name ?? '-',
                    'email' => $inv->mitra?->email ?? '-',
                    'workshop_name' => $inv->mitra?->workshop_name ?? '-',
                    'is_active' => (bool) $inv->mitra?->is_active,
                ],
            ];
        });

        $summary = [
            'unpaid_count' => MitraCommissionInvoice::where('status', MitraCommissionInvoice::STATUS_UNPAID)->count(),
            'pending_review_count' => MitraCommissionInvoice::where('status', MitraCommissionInvoice::STATUS_PENDING_REVIEW)->count(),
            'overdue_count' => MitraCommissionInvoice::where('status', MitraCommissionInvoice::STATUS_OVERDUE)->count(),
            'paid_count' => MitraCommissionInvoice::where('status', MitraCommissionInvoice::STATUS_PAID)->count(),
            'total_outstanding' => (float) MitraCommissionInvoice::whereIn('status', [
                MitraCommissionInvoice::STATUS_UNPAID,
                MitraCommissionInvoice::STATUS_PENDING_REVIEW,
                MitraCommissionInvoice::STATUS_OVERDUE,
            ])->sum('commission_amount'),
            'total_paid' => (float) MitraCommissionInvoice::where('status', MitraCommissionInvoice::STATUS_PAID)->sum('commission_amount'),
        ];

        $periods = MitraCommissionInvoice::select('period_month')
            ->distinct()
            ->orderByDesc('period_month')
            ->pluck('period_month')
            ->values()
            ->all();

        return Inertia::render('Admin/Commissions/Index', [
            'invoices' => $invoices,
            'summary' => $summary,
            'periods' => $periods,
            'filters' => [
                'status' => $status,
                'period' => $period,
                'search' => $search,
            ],
        ]);
    }

    public function generate(Request $request)
    {
        $validated = $request->validate([
            'period_month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $period = $validated['period_month'] ?? null;
        $generated = $this->billingService->generateForMonth($period);
        $overdue = $this->billingService->enforceOverdue();

        AdminActivityLog::record(
            'commission.generated',
            'commission_invoice',
            null,
            $period ? "Rekap Komisi {$period}" : 'Rekap Komisi Bulan Lalu',
            [
                'period' => $period ?? now('Asia/Jakarta')->subMonthNoOverflow()->format('Y-m'),
                'generated' => $generated,
                'overdue' => $overdue,
            ],
            $request,
        );

        return redirect()->back(fallback: route('admin.komisi.index'))
            ->with('success', "Rekap selesai: {$generated} tagihan dibuat/diperbarui, {$overdue} tagihan ditandai menunggak.");
    }

    public function approve(Request $request, int $id)
    {
        $invoice = MitraCommissionInvoice::with('mitra')->findOrFail($id);

        if ($invoice->status === MitraCommissionInvoice::STATUS_PAID) {
            return redirect()->back(fallback: route('admin.komisi.index'))
                ->with('error', 'Tagihan komisi ini sudah berstatus lunas.');
        }

        $updated = $this->billingService->approvePayment($invoice, (int) Auth::id());

        $mitraLabel = $updated->mitra?->workshop_name ?: ($updated->mitra?->name ?? 'Mitra');
        AdminActivityLog::record(
            'commission.approved',
            'commission_invoice',
            $updated->id,
            "{$mitraLabel} ({$updated->periodLabel()})",
            [
                'period' => $updated->period_month,
                'commission_amount' => (float) $updated->commission_amount,
                'mitra_id' => $updated->mitra_id,
            ],
            $request,
        );

        if ($updated->mitra) {
            $formattedAmount = 'Rp '.number_format((float) $updated->commission_amount, 0, ',', '.');
            $this->fcmService->sendToUser(
                $updated->mitra,
                'Tagihan Komisi Lunas',
                "Pembayaran komisi periode {$updated->periodLabel()} telah diverifikasi lunas. Akun bengkel Anda aktif kembali.",
                [
                    'type' => 'commission_paid',
                    'invoice_id' => (string) $updated->id,
                    'period_month' => (string) $updated->period_month,
                    'period_label' => (string) $updated->periodLabel(),
                    'amount_formatted' => $formattedAmount,
                    'channel_id' => FcmService::CHANNEL_GENERAL,
                ]
            );
        }

        return redirect()->back(fallback: route('admin.komisi.index'))
            ->with('success', "Tagihan komisi {$updated->periodLabel()} berhasil ditandai Lunas dan akun mitra diaktifkan kembali.");
    }

    public function reject(Request $request, int $id)
    {
        $validated = $request->validate([
            'rejection_note' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'rejection_note.required' => 'Alasan penolakan bukti setor wajib diisi.',
            'rejection_note.min' => 'Alasan penolakan minimal 5 karakter.',
        ]);

        $invoice = MitraCommissionInvoice::with('mitra')->findOrFail($id);

        if ($invoice->status === MitraCommissionInvoice::STATUS_PAID) {
            return redirect()->back(fallback: route('admin.komisi.index'))
                ->with('error', 'Tagihan yang sudah lunas tidak dapat ditolak.');
        }

        $updated = $this->billingService->rejectPayment($invoice, $validated['rejection_note']);

        $mitraLabel = $updated->mitra?->workshop_name ?: ($updated->mitra?->name ?? 'Mitra');
        AdminActivityLog::record(
            'commission.rejected',
            'commission_invoice',
            $updated->id,
            "{$mitraLabel} ({$updated->periodLabel()})",
            [
                'period' => $updated->period_month,
                'reason' => trim($validated['rejection_note']),
                'mitra_id' => $updated->mitra_id,
            ],
            $request,
        );

        if ($updated->mitra) {
            $formattedAmount = 'Rp '.number_format((float) $updated->commission_amount, 0, ',', '.');
            $this->fcmService->sendToUser(
                $updated->mitra,
                'Bukti Setor Komisi Ditolak',
                "Bukti setor periode {$updated->periodLabel()} ditolak: {$validated['rejection_note']}. Mohon unggah ulang bukti transfer yang valid.",
                [
                    'type' => 'commission_rejected',
                    'invoice_id' => (string) $updated->id,
                    'period_month' => (string) $updated->period_month,
                    'period_label' => (string) $updated->periodLabel(),
                    'amount_formatted' => $formattedAmount,
                    'channel_id' => FcmService::CHANNEL_GENERAL,
                ]
            );
        }

        return redirect()->back(fallback: route('admin.komisi.index'))
            ->with('success', 'Bukti setor komisi ditolak dan mitra telah diberi catatan revisi.');
    }

    public function showProof(int $id)
    {
        $invoice = MitraCommissionInvoice::findOrFail($id);

        if (empty($invoice->payment_proof) || ! Storage::disk('local')->exists($invoice->payment_proof)) {
            abort(404, 'Bukti transfer tidak ditemukan.');
        }

        return Storage::disk('local')->response($invoice->payment_proof);
    }
}
