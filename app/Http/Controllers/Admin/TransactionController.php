<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\User;
use App\Services\FinancialService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TransactionController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $method = $request->query('method');
        $mitraId = $request->query('mitra_id');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $search = $request->query('search');

        $query = $this->buildFilteredQuery($request);

        $summaryQuery = clone $query;
        $totalNominal = (float) $summaryQuery->sum('amount');
        $totalPlatformFee = (float) $summaryQuery->sum('platform_fee');
        $totalMitraEarnings = (float) $summaryQuery->sum('mitra_earnings');
        $totalTransaksi = $summaryQuery->count();

        $anomaly = FinancialService::getAnomalyRawSql();
        $anomalyCount = (clone $query)->whereRaw($anomaly['sql'], $anomaly['bindings'])->count();

        $mitras = User::where('role', 'mitra')
            ->orderBy('workshop_name')
            ->orderBy('name')
            ->get(['id', 'name', 'workshop_name'])
            ->map(fn (User $m) => [
                'id' => $m->id,
                'label' => $m->workshop_name ?: $m->name,
            ])
            ->values()
            ->all();

        $payments = $query->paginate(10)->withQueryString()->through(function (Payment $p) {
            $expectedFee = round($p->amount * 0.10, 2);
            $expectedEarnings = round($p->amount - $expectedFee, 2);
            $isAnomaly = (abs($p->platform_fee - $expectedFee) > 0.01) || (abs($p->mitra_earnings - $expectedEarnings) > 0.01);

            return [
                'id' => $p->id,
                'service_request_id' => $p->service_request_id,
                'service_code' => $p->serviceRequest?->service_code ?? '-',
                'created_at_date' => $p->created_at ? $p->created_at->format('d/m/Y') : '-',
                'created_at_time' => $p->created_at ? $p->created_at->format('H:i') : '-',
                'rider_name' => $p->serviceRequest?->user?->name ?? '-',
                'rider_phone' => $p->serviceRequest?->user?->phone ?? '-',
                'mitra_workshop_name' => $p->serviceRequest?->mitra?->workshop_name ?? ($p->serviceRequest?->mitra?->name ?? '-'),
                'mitra_owner_name' => $p->serviceRequest?->mitra?->name ?? '-',
                'amount' => (float) $p->amount,
                'platform_fee' => (float) $p->platform_fee,
                'mitra_earnings' => (float) $p->mitra_earnings,
                'payment_method' => $p->payment_method,
                'payment_status' => $p->payment_status,
                'is_anomaly' => $isAnomaly,
            ];
        });

        return Inertia::render('Admin/Transactions/Index', [
            'payments' => $payments,
            'mitras' => $mitras,
            'filters' => [
                'status' => $status ?? '',
                'method' => $method ?? '',
                'mitra_id' => $mitraId ? (string) $mitraId : '',
                'start_date' => $startDate ?? '',
                'end_date' => $endDate ?? '',
                'search' => $search ?? '',
            ],
            'summary' => [
                'totalNominal' => $totalNominal,
                'totalPlatformFee' => $totalPlatformFee,
                'totalMitraEarnings' => $totalMitraEarnings,
                'totalTransaksi' => $totalTransaksi,
                'anomalyCount' => $anomalyCount,
            ],
        ]);
    }

    public function exportCsv(Request $request)
    {
        $query = $this->buildFilteredQuery($request);

        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Tidak dapat membuka output ekspor CSV.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Kode Order',
                'Tanggal WIB',
                'Pengendara',
                'Bengkel Mitra',
                'Metode',
                'Status',
                'Total Nominal',
                'Komisi Platform (10%)',
                'Pendapatan Mitra (90%)',
            ], ',', '"', '');

            foreach ($query->cursor() as $payment) {
                $serviceRequest = $payment->serviceRequest;
                $rider = $serviceRequest?->user;
                $mitra = $serviceRequest?->mitra;

                fputcsv($output, [
                    $this->spreadsheetSafeValue($serviceRequest?->service_code ?? '-'),
                    $payment->created_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB',
                    $this->spreadsheetSafeValue($rider?->name ?? '-'),
                    $this->spreadsheetSafeValue($mitra?->workshop_name ?: ($mitra?->name ?? '-')),
                    $payment->payment_method,
                    $payment->payment_status,
                    $payment->amount,
                    $payment->platform_fee,
                    $payment->mitra_earnings,
                ], ',', '"', '');
            }

            fclose($output);
        }, 'transaksi-' . now('Asia/Jakarta')->format('Ymd-His') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function printReport(Request $request)
    {
        $query = $this->buildFilteredQuery($request);
        $summaryQuery = clone $query;
        $totalNominal = (float) $summaryQuery->sum('amount');
        $totalPlatformFee = (float) $summaryQuery->sum('platform_fee');
        $totalMitraEarnings = (float) $summaryQuery->sum('mitra_earnings');
        $totalTransaksi = $summaryQuery->count();
        $payments = $query->get();

        return view('admin.transactions.print', compact(
            'payments',
            'totalNominal',
            'totalPlatformFee',
            'totalMitraEarnings',
            'totalTransaksi'
        ));
    }

    private function buildFilteredQuery(Request $request): Builder
    {
        $status = $request->query('status');
        $method = $request->query('method');
        $mitraId = $request->query('mitra_id');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $search = $request->query('search');

        $query = Payment::with(['serviceRequest.user', 'serviceRequest.mitra'])->latest('created_at');

        if ($mitraId) {
            $query->whereHas('serviceRequest', function ($q) use ($mitraId) {
                $q->where('mitra_id', $mitraId);
            });
        }

        if ($status && in_array($status, ['pending', 'paid', 'failed'])) {
            $query->where('payment_status', $status);
        }

        if ($method && in_array($method, ['qris', 'transfer_bank', 'tunai'])) {
            $query->where('payment_method', $method);
        }

        if ($startDate) {
            $query->where('created_at', '>=', Carbon::parse($startDate)->startOfDay());
        }
        if ($endDate) {
            $query->where('created_at', '<=', Carbon::parse($endDate)->endOfDay());
        }

        if ($search) {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->whereHas('serviceRequest', function ($q) use ($search, $like) {
                $q->where('service_code', $like, "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search, $like) {
                        $uq->where('name', $like, "%{$search}%");
                    })
                    ->orWhereHas('mitra', function ($mq) use ($search, $like) {
                        $mq->where('name', $like, "%{$search}%")
                            ->orWhere('workshop_name', $like, "%{$search}%");
                    });
            });
        }

        return $query;
    }

    private function spreadsheetSafeValue(string $value): string
    {
        return preg_match('/^[\s\x00-\x1F]*[=+\-@]/', $value) ? "'" . $value : $value;
    }
}
