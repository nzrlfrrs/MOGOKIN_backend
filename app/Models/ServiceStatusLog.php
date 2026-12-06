<?php

namespace App\Models;

use App\Observers\ServiceStatusLogObserver;
use App\Services\FcmService;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Casts\Attribute;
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

    /**
     * Label status pesanan berbahasa Indonesia bebas snake_case.
     */
    public static function statusLabel(?string $status): string
    {
        $normalized = strtolower(trim((string) $status));

        return match ($normalized) {
            'mencari_montir' => 'Mencari Montir',
            'diterima' => 'Pesanan Diterima',
            'menuju_lokasi' => 'Menuju Lokasi',
            'tiba' => 'Tiba di Lokasi',
            'inspeksi' => 'Inspeksi Kendaraan',
            'menunggu_pembayaran' => 'Menunggu Pembayaran',
            'selesai' => 'Selesai',
            'dibatalkan' => 'Dibatalkan',
            '' => '-',
            default => ucwords(str_replace('_', ' ', $normalized)),
        };
    }

    /**
     * Rapikan catatan log status lama atau baru agar bebas token mentah.
     */
    public static function sanitizeNotes(?string $notes): ?string
    {
        if ($notes === null) {
            return null;
        }

        $clean = (string) Payment::sanitizeNotes($notes);

        $clean = preg_replace_callback(
            '/\b(Status diperbarui menjadi)\s+(mencari_montir|diterima|menuju_lokasi|tiba|inspeksi|menunggu_pembayaran|selesai|dibatalkan)(?=\s*$|[.,;!?])/i',
            function (array $m): string {
                $raw = $m[2];
                // Hindari mengganti teks berformat huruf kapital ("Selesai." / "Dibatalkan.") bila sudah rapi.
                if ($raw !== strtolower($raw)) {
                    return $m[0];
                }

                return $m[1] . ' ' . self::statusLabel($raw);
            },
            $clean
        ) ?? $clean;

        return preg_replace_callback(
            '/\b(mencari_montir|menuju_lokasi|menunggu_pembayaran)\b/i',
            fn (array $m) => self::statusLabel(strtolower($m[1])),
            $clean
        ) ?? $clean;
    }

    protected function notes(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => self::sanitizeNotes($value),
        );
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
                'body' => 'Status pesanan servis ' . $code . ' diperbarui menjadi ' . self::statusLabel($this->status) . '.',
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
