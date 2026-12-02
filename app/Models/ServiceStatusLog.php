<?php

namespace App\Models;

use App\Observers\ServiceStatusLogObserver;
use App\Services\FcmService;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy([ServiceStatusLogObserver::class])]
class ServiceStatusLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'service_request_id',
        'status',
        'is_active',
        'status_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'status_at' => 'datetime',
        ];
    }

    public function serviceRequest()
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    /**
     * Dapatkan judul dan isi notifikasi berdasarkan status (Bahasa Indonesia).
     *
     * @return array{title: string, body: string}
     */
    public function getNotificationMessage(): array
    {
        $code = $this->serviceRequest?->service_code ?? 'pesanan';

        return match ($this->status) {
            'mencari_montir' => [
                'title' => 'Mencari Montir',
                'body' => "Permintaan servis {$code} sedang mencari montir terdekat.",
            ],
            'diterima' => [
                'title' => 'Pesanan Diterima',
                'body' => "Montir telah menerima pesanan servis {$code}.",
            ],
            'menuju_lokasi' => [
                'title' => 'Montir Menuju Lokasi',
                'body' => "Montir sedang dalam perjalanan menuju lokasi Anda untuk pesanan {$code}.",
            ],
            'tiba' => [
                'title' => 'Montir Tiba di Lokasi',
                'body' => "Montir telah tiba di lokasi Anda untuk pesanan {$code}.",
            ],
            'inspeksi' => [
                'title' => 'Pemeriksaan Kendaraan',
                'body' => "Montir sedang melakukan pemeriksaan kendaraan pada pesanan {$code}.",
            ],
            'menunggu_pembayaran' => [
                'title' => 'Menunggu Pembayaran',
                'body' => "Inspeksi pesanan {$code} telah selesai. Silakan lakukan pembayaran.",
            ],
            'selesai' => [
                'title' => 'Layanan Selesai',
                'body' => "Pesanan servis {$code} telah selesai. Terima kasih telah menggunakan layanan Mogokin.",
            ],
            'dibatalkan' => [
                'title' => 'Pesanan Dibatalkan',
                'body' => $this->notes
                    ? "Pesanan servis {$code} telah dibatalkan: {$this->notes}"
                    : "Pesanan servis {$code} telah dibatalkan.",
            ],
            default => [
                'title' => 'Pembaruan Status Pesanan',
                'body' => "Status pesanan servis {$code} diperbarui menjadi {$this->status}.",
            ],
        };
    }

    /**
     * Kirim notifikasi status servis ke pemilik pesanan (pengendara).
     * Memastikan satu notifikasi terkirim tepat ke pemilik order (bukan mitra).
     *
     * @return bool
     */
    public function sendStatusNotification(): bool
    {
        $this->loadMissing(['serviceRequest.user', 'serviceRequest.mitra']);
        $order = $this->serviceRequest;

        if (! $order || ! $order->user) {
            return false;
        }

        $message = $this->getNotificationMessage();
        $workshopName = (string) ($order->mitra?->workshop_name ?: $order->mitra?->name ?: '');
        $fcmService = app(FcmService::class);

        return $fcmService->sendDataOnlyToUser(
            $order->user,
            [
                'type' => 'order_status_progress',
                'title' => (string) $message['title'],
                'body' => (string) $message['body'],
                'service_request_id' => (string) $order->id,
                'service_code' => (string) ($order->service_code ?? ''),
                'status' => (string) $this->status,
                'workshop_name' => $workshopName,
                'mechanic_name' => (string) ($order->mitra?->name ?: ''),
                'total_amount' => (string) ($order->total_amount ?? 0),
            ]
        );
    }
}
