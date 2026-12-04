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
        $status = $this->stringQuery($request, 'status');
        $method = $this->stringQuery($request, 'method');
        $mitraId = $this->numericStringQuery($request, 'mitra_id');
        $startDate = $this->validDateString($this->stringQuery($request, 'start_date'));
        $endDate = $this->validDateString($this->stringQuery($request, 'end_date'));
        $search = $this->stringQuery($request, 'search');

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
            $createdAtWib = $p->created_at?->copy()->setTimezone('Asia/Jakarta');

            return [
                'id' => $p->id,
                'service_request_id' => $p->service_request_id,
                'service_code' => $p->serviceRequest?->service_code ?? '-',
                'created_at_date' => $createdAtWib ? $createdAtWib->format('d/m/Y') : '-',
                'created_at_time' => $createdAtWib ? $createdAtWib->format('H:i') : '-',
                'rider_name' => $p->serviceRequest?->user?->name ?? '-',
                'rider_phone' => $p->serviceRequest?->user?->phone ?? '-',
                'mitra_workshop_name' => $p->serviceRequest?->mitra?->workshop_name ?? ($p->serviceRequest?->mitra?->name ?? '-'),
                'mitra_owner_name' => $p->serviceRequest?->mitra?->name ?? '-',
                'amount' => (float) $p->amount,
                'platform_fee' => (float) $p->platform_fee,
                'mitra_earnings' => (float) $p->mitra_earnings,
                'payment_method' => $p->payment_method,
                'payment_method_label' => self::formatPaymentMethodLabel($p->payment_method),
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

                $createdAtWib = $payment->created_at
                    ? $payment->created_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB'
                    : '-';

                fputcsv($output, [
                    $this->spreadsheetSafeValue($serviceRequest?->service_code ?? '-'),
                    $createdAtWib,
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
        $status = $this->stringQuery($request, 'status');
        $method = $this->stringQuery($request, 'method');
        $mitraId = $this->numericStringQuery($request, 'mitra_id');
        $startDate = $this->validDateString($this->stringQuery($request, 'start_date'));
        $endDate = $this->validDateString($this->stringQuery($request, 'end_date'));
        $search = $this->stringQuery($request, 'search');

        $query = $this->buildFilteredQuery($request);
        $summaryQuery = clone $query;
        $totalNominal = (float) $summaryQuery->sum('amount');
        $totalPlatformFee = (float) $summaryQuery->sum('platform_fee');
        $totalMitraEarnings = (float) $summaryQuery->sum('mitra_earnings');
        $totalTransaksi = $summaryQuery->count();

        $anomaly = FinancialService::getAnomalyRawSql();
        $anomalyCount = (clone $query)->whereRaw($anomaly['sql'], $anomaly['bindings'])->count();

        $payments = $query->get();

        $activeFilterBadges = [];
        if ($startDate !== '' && $endDate !== '') {
            $activeFilterBadges[] = [
                'label' => 'Periode',
                'value' => $this->formatIndonesianDate($startDate) . ' - ' . $this->formatIndonesianDate($endDate),
            ];
        } elseif ($startDate !== '') {
            $activeFilterBadges[] = [
                'label' => 'Mulai',
                'value' => $this->formatIndonesianDate($startDate),
            ];
        } elseif ($endDate !== '') {
            $activeFilterBadges[] = [
                'label' => 'Sampai',
                'value' => $this->formatIndonesianDate($endDate),
            ];
        }

        if ($status !== '' && in_array($status, ['pending', 'pending_confirmation', 'paid', 'failed'], true)) {
            $activeFilterBadges[] = [
                'label' => 'Status',
                'value' => self::formatPaymentStatusLabel($status),
            ];
        }

        if ($method !== '' && in_array($method, ['qris', 'transfer_bank', 'tunai'], true)) {
            $activeFilterBadges[] = [
                'label' => 'Metode',
                'value' => self::formatPaymentMethodLabel($method),
            ];
        }

        if ($mitraId !== '') {
            $mitra = User::find((int) $mitraId, ['id', 'name', 'workshop_name']);
            $activeFilterBadges[] = [
                'label' => 'Bengkel',
                'value' => $mitra ? ($mitra->workshop_name ?: $mitra->name) : 'Mitra #' . $mitraId,
            ];
        }

        if ($search !== '') {
            $activeFilterBadges[] = [
                'label' => 'Pencarian',
                'value' => '"' . $search . '"',
            ];
        }

        $statusBreakdown = [
            'paid' => [
                'label' => 'Lunas',
                'count' => $payments->where('payment_status', 'paid')->count(),
                'amount' => (float) $payments->where('payment_status', 'paid')->sum('amount'),
            ],
            'pending' => [
                'label' => 'Menunggu',
                'count' => $payments->whereIn('payment_status', ['pending', 'pending_confirmation'])->count(),
                'amount' => (float) $payments->whereIn('payment_status', ['pending', 'pending_confirmation'])->sum('amount'),
            ],
            'failed' => [
                'label' => 'Gagal',
                'count' => $payments->where('payment_status', 'failed')->count(),
                'amount' => (float) $payments->where('payment_status', 'failed')->sum('amount'),
            ],
        ];

        $methodBreakdown = [
            'qris' => [
                'label' => 'QRIS',
                'count' => $payments->where('payment_method', 'qris')->count(),
                'amount' => (float) $payments->where('payment_method', 'qris')->sum('amount'),
            ],
            'transfer_bank' => [
                'label' => 'Transfer Bank',
                'count' => $payments->where('payment_method', 'transfer_bank')->count(),
                'amount' => (float) $payments->where('payment_method', 'transfer_bank')->sum('amount'),
            ],
            'tunai' => [
                'label' => 'Tunai',
                'count' => $payments->where('payment_method', 'tunai')->count(),
                'amount' => (float) $payments->where('payment_method', 'tunai')->sum('amount'),
            ],
        ];

        $nowWib = now('Asia/Jakarta');
        $reportNumber = 'RKP-' . $nowWib->format('Ymd-His');
        $printedAtWib = $nowWib->format('d/m/Y H:i') . ' WIB';
        $printedBy = $request->user()?->name ?: 'Admin MOGOKIN';

        return view('admin.transactions.print', compact(
            'payments',
            'totalNominal',
            'totalPlatformFee',
            'totalMitraEarnings',
            'totalTransaksi',
            'anomalyCount',
            'activeFilterBadges',
            'statusBreakdown',
            'methodBreakdown',
            'reportNumber',
            'printedAtWib',
            'printedBy'
        ));
    }

    public static function formatPaymentMethodLabel(?string $method): string
    {
        return match ($method) {
            'qris' => 'QRIS',
            'transfer_bank' => 'Transfer Bank',
            'tunai' => 'Tunai',
            default => $method ? ucwords(str_replace('_', ' ', $method)) : '-',
        };
    }

    public static function formatPaymentStatusLabel(?string $status): string
    {
        return match ($status) {
            'paid' => 'Lunas',
            'pending_confirmation' => 'Menunggu Konfirmasi',
            'failed' => 'Gagal',
            default => 'Menunggu',
        };
    }

    private function formatIndonesianDate(string $ymd): string
    {
        $months = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];
        $parsed = Carbon::createFromFormat('Y-m-d', $ymd, 'Asia/Jakarta');

        return $parsed->format('d') . ' ' . ($months[$parsed->month] ?? $parsed->format('M')) . ' ' . $parsed->format('Y');
    }

    private function buildFilteredQuery(Request $request): Builder
    {
        $status = $this->stringQuery($request, 'status');
        $method = $this->stringQuery($request, 'method');
        $mitraId = $this->numericStringQuery($request, 'mitra_id');
        $startDate = $this->validDateString($this->stringQuery($request, 'start_date'));
        $endDate = $this->validDateString($this->stringQuery($request, 'end_date'));
        $search = $this->stringQuery($request, 'search');

        $query = Payment::with(['serviceRequest.user', 'serviceRequest.mitra'])->latest('created_at');

        if ($mitraId !== '') {
            $query->whereHas('serviceRequest', function ($q) use ($mitraId) {
                $q->where('mitra_id', (int) $mitraId);
            });
        }

        if ($status !== '' && in_array($status, ['pending', 'pending_confirmation', 'paid', 'failed'], true)) {
            $query->where('payment_status', $status);
        }

        if ($method !== '' && in_array($method, ['qris', 'transfer_bank', 'tunai'], true)) {
            $query->where('payment_method', $method);
        }

        if ($startDate !== '') {
            $startUtc = Carbon::createFromFormat('Y-m-d', $startDate, 'Asia/Jakarta')->startOfDay()->utc();
            $query->where('created_at', '>=', $startUtc);
        }
        if ($endDate !== '') {
            $endUtc = Carbon::createFromFormat('Y-m-d', $endDate, 'Asia/Jakarta')->endOfDay()->utc();
            $query->where('created_at', '<=', $endUtc);
        }

        if ($search !== '') {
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

    private function stringQuery(Request $request, string $key): string
    {
        $val = $request->query($key);

        return is_string($val) ? trim($val) : '';
    }

    private function numericStringQuery(Request $request, string $key): string
    {
        $val = $request->query($key);

        return is_scalar($val) && ctype_digit((string) $val) ? (string) $val : '';
    }

    private function validDateString(string $date): string
    {
        if ($date === '') {
            return '';
        }

        try {
            $parsed = Carbon::parse($date, 'Asia/Jakarta');

            return $parsed->format('Y-m-d');
        } catch (\Throwable) {
            return '';
        }
    }

    private function spreadsheetSafeValue(string $value): string
    {
        return preg_match('/^[\s\x00-\x1F]*[=+\-@]/', $value) ? "'" . $value : $value;
    }
}
