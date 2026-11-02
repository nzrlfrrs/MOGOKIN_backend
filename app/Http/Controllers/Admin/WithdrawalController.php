<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Withdrawal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WithdrawalController extends Controller
{
    /**
     * Tampilkan daftar permintaan penarikan saldo mitra.
     */
    public function index(Request $request)
    {
        $status = $request->query('status');

        $query = Withdrawal::with('user')->latest('created_at');

        if ($status && in_array($status, ['pending', 'processing', 'paid', 'rejected'])) {
            $query->where('status', $status);
        }

        $withdrawals = $query->paginate(10)->withQueryString();

        $summary = [
            'pending_count' => Withdrawal::where('status', 'pending')->count(),
            'pending_total' => (float) Withdrawal::where('status', 'pending')->sum('amount'),
        ];

        return view('admin.withdrawals.index', compact('withdrawals', 'status', 'summary'));
    }

    /**
     * Tandai penarikan sudah ditransfer manual ke rekening mitra.
     *
     * Status akhir `paid`, bukan `processing`: proyek ini belum punya payment gateway
     * (batas ruang lingkup ke dosen), jadi admin mentransfer manual lalu menandai lunas
     * dalam satu aksi. Status `processing` tetap dikenali skema untuk jalur otomatis nanti.
     */
    public function approve($id)
    {
        DB::transaction(function () use ($id) {
            $withdrawal = Withdrawal::where('id', $id)->lockForUpdate()->firstOrFail();

            if ($withdrawal->status === 'rejected') {
                return;
            }

            $withdrawal->update([
                'status' => 'paid',
                'processed_at' => now(),
            ]);
        });

        return redirect()->route('admin.penarikan.index')
            ->with('success', 'Permintaan penarikan saldo ditandai sudah ditransfer.');
    }

    /**
     * Tolak permintaan penarikan dengan alasan wajib.
     *
     * Saldo dihitung sebagai totalEarnings − sum(status IN pending,processing,paid), jadi
     * begitu status jadi rejected nominal kembali tersedia tanpa penyesuaian saldo terpisah.
     */
    public function reject(Request $request, $id)
    {
        $request->validate([
            'note' => ['required', 'string', 'min:5'],
        ], [
            'note.required' => 'Alasan penolakan wajib diisi.',
            'note.min' => 'Alasan penolakan minimal 5 karakter.',
        ]);

        DB::transaction(function () use ($id, $request) {
            $withdrawal = Withdrawal::where('id', $id)->lockForUpdate()->firstOrFail();

            $withdrawal->update([
                'status' => 'rejected',
                'note' => $request->note,
                'processed_at' => now(),
            ]);
        });

        return redirect()->route('admin.penarikan.index')
            ->with('success', 'Permintaan penarikan saldo ditolak. Saldo mitra kembali tersedia.');
    }
}
