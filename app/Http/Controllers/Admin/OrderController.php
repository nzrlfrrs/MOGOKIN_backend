<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceRequest;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    /**
     * Tampilkan detail order & riwayat timeline audit trail (Layar A05).
     */
    public function show($id): Response
    {
        $order = ServiceRequest::with([
            'user',
            'mitra',
            'vehicle',
            'serviceItems',
            'statusLogs' => function ($q) {
                $q->orderBy('status_at', 'asc');
            },
            'activeStatusLog',
            'payment',
            'review',
        ])->findOrFail($id);

        $statusLabels = [
            'mencari_montir' => ['label' => 'Mencari Montir', 'variant' => 'warning'],
            'diterima' => ['label' => 'Diterima', 'variant' => 'info'],
            'menuju_lokasi' => ['label' => 'Menuju Lokasi', 'variant' => 'info'],
            'tiba' => ['label' => 'Tiba di Lokasi', 'variant' => 'info'],
            'inspeksi' => ['label' => 'Tahap Inspeksi', 'variant' => 'warning'],
            'menunggu_pembayaran' => ['label' => 'Menunggu Pembayaran', 'variant' => 'warning'],
            'selesai' => ['label' => 'Selesai', 'variant' => 'success'],
            'dibatalkan' => ['label' => 'Dibatalkan', 'variant' => 'danger'],
        ];

        $activeStatus = $order->activeStatusLog?->status ?? 'mencari_montir';
        $activeBadge = $statusLabels[$activeStatus] ?? [
            'label' => ucwords(str_replace('_', ' ', $activeStatus)),
            'variant' => 'info',
        ];

        $mappedStatusLogs = $order->statusLogs->map(function ($log, $index) use ($statusLabels) {
            $meta = $statusLabels[$log->status] ?? [
                'label' => ucwords(str_replace('_', ' ', $log->status)),
                'variant' => 'neutral',
            ];

            return [
                'id' => $log->id,
                'step' => $index + 1,
                'status' => $log->status,
                'status_label' => $meta['label'],
                'is_active' => (bool) $log->is_active,
                'status_at_formatted' => $log->status_at ? $log->status_at->copy()->setTimezone('Asia/Jakarta')->format('H:i') . ' WIB' : '-',
                'date_formatted' => $log->status_at ? $log->status_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y') : '-',
                'notes' => $log->notes,
                'is_rejected_by_mitra' => $log->notes && str_starts_with($log->notes, 'Ditolak mitra'),
            ];
        })->values()->all();

        return Inertia::render('Admin/Orders/Show', [
            'order' => [
                'id' => $order->id,
                'service_code' => $order->service_code,
                'problem_type' => $order->problem_type,
                'problem_type_label' => ucwords(str_replace('_', ' ', (string) $order->problem_type)),
                'problem_description' => $order->problem_description,
                'diagnosis' => $order->diagnosis,
                'pickup_address' => $order->pickup_address,
                'pickup_latitude' => (float) $order->pickup_latitude,
                'pickup_longitude' => (float) $order->pickup_longitude,
                'call_fee' => (float) $order->call_fee,
                'service_fee' => (float) $order->service_fee,
                'total_amount' => (float) $order->total_amount,
                'created_at_formatted' => $order->created_at ? $order->created_at->copy()->setTimezone('Asia/Jakarta')->format('d F Y, H:i') . ' WIB' : '-',
                'active_status' => $activeStatus,
                'status_badge' => $activeBadge,
                'user' => $order->user ? [
                    'id' => $order->user->id,
                    'name' => $order->user->name,
                    'phone' => $order->user->phone ?? '-',
                    'email' => $order->user->email ?? '-',
                ] : null,
                'mitra' => $order->mitra ? [
                    'id' => $order->mitra->id,
                    'name' => $order->mitra->name,
                    'workshop_name' => $order->mitra->workshop_name ?? 'Bengkel Mitra',
                    'phone' => $order->mitra->phone ?? '-',
                    'email' => $order->mitra->email ?? '-',
                ] : null,
                'vehicle' => $order->vehicle ? [
                    'id' => $order->vehicle->id,
                    'name' => $order->vehicle->name ?? 'Motor Pengendara',
                    'plate' => $order->vehicle->plate ?? '-',
                    'color' => $order->vehicle->color ?? 'Standar',
                ] : null,
                'service_items' => $order->serviceItems->map(fn ($item) => [
                    'id' => $item->id,
                    'item_name' => $item->item_name,
                    'item_price' => (float) $item->item_price,
                    'quantity' => (int) $item->quantity,
                    'subtotal' => (float) $item->subtotal,
                ])->values()->all(),
                'payment' => $order->payment ? [
                    'id' => $order->payment->id,
                    'payment_method' => $order->payment->payment_method,
                    'payment_status' => $order->payment->payment_status,
                    'payment_proof' => $order->payment->payment_proof,
                    'payment_proof_url' => $order->payment->payment_proof
                        ? '/storage/' . ltrim($order->payment->payment_proof, '/')
                        : null,
                    'amount' => (float) $order->payment->amount,
                    'platform_fee' => (float) $order->payment->platform_fee,
                    'mitra_earnings' => (float) $order->payment->mitra_earnings,
                    'paid_at_formatted' => $order->payment->paid_at ? $order->payment->paid_at->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB' : '-',
                ] : null,
                'review' => $order->review ? [
                    'id' => $order->review->id,
                    'rating' => (int) $order->review->rating,
                    'comment' => $order->review->comment,
                    'created_at_formatted' => $order->review->created_at ? $order->review->created_at->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i') : '-',
                ] : null,
                'status_logs' => $mappedStatusLogs,
            ],
        ]);
    }
}
