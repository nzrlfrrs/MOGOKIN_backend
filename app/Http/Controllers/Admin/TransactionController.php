<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    /**
     * Tampilkan tabel transaksi & rekonsiliasi finansial (Layar A04).
     */
    public function index(Request $request)
    {
        $status = $request->query('status');
        $method = $request->query('method');
        $mitraId = $request->query('mitra_id');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $search = $request->query('search');

        $query = $this->buildFilteredQuery($request);

        // Hitung baris ringkasan rekonsiliasi finansial berdasarkan query filter yang aktif
        $summaryQuery = clone $query;
        $totalNominal = (float) $summaryQuery->sum('amount');
        $totalPlatformFee = (float) $summaryQuery->sum('platform_fee');
        $totalMitraEarnings = (float) $summaryQuery->sum('mitra_earnings');
        $totalTransaksi = $summaryQuery->count();

        // Deteksi anomali formula: baris dengan selisih pembagian hasil terikat pada FinancialService
        $anomaly = \App\Services\FinancialService::getAnomalyRawSql();
        $anomalyCount = (clone $query)->whereRaw($anomaly['sql'], $anomaly['bindings'])->count();

        // Daftar seluruh bengkel mitra untuk dropdown filter
        $mitras = \App\Models\User::where('role', 'mitra')
            ->orderBy('workshop_name')
            ->orderBy('name')
            ->get(['id', 'name', 'workshop_name']);

        // Paginasi 10 transaksi per halaman
        $payments = $query->paginate(10)->withQueryString();

        return view('admin.transactions.index', compact(
            'payments',
            'status',
            'method',
            'mitraId',
            'mitras',
            'startDate',
            'endDate',
            'search',
            'totalNominal',
            'totalPlatformFee',
            'totalMitraEarnings',
            'totalTransaksi',
            'anomalyCount'
        ));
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

            $query->chunkById(500, function ($payments) use ($output) {
                foreach ($payments as $payment) {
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
            });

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
            $like = \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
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
