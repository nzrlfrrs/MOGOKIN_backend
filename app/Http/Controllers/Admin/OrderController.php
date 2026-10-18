<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceRequest;

class OrderController extends Controller
{
    /**
     * Tampilkan detail order & riwayat timeline audit trail (Layar A05).
     */
    public function show($id)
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

        return view('admin.orders.show', compact('order'));
    }
}
