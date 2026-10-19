<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Carbon\Carbon;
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

        $query = Payment::with(['serviceRequest.user', 'serviceRequest.mitra'])->latest('created_at');

        // Filter per bengkel mitra
        if ($mitraId) {
            $query->whereHas('serviceRequest', function ($q) use ($mitraId) {
                $q->where('mitra_id', $mitraId);
            });
        }

        // Filter status pembayaran (pending / paid / failed)
        if ($status && in_array($status, ['pending', 'paid', 'failed'])) {
            $query->where('payment_status', $status);
        }

        // Filter metode pembayaran (qris / transfer_bank / tunai)
        if ($method && in_array($method, ['qris', 'transfer_bank', 'tunai'])) {
            $query->where('payment_method', $method);
        }

        // Filter rentang tanggal (inklusif di kedua ujungnya)
        if ($startDate) {
            $query->where('created_at', '>=', Carbon::parse($startDate)->startOfDay());
        }
        if ($endDate) {
            $query->where('created_at', '<=', Carbon::parse($endDate)->endOfDay());
        }

        // Pencarian: kode order / nama pengendara / nama mitra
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
}
