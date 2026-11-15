<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Verification extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'id_card_number',
        'id_card_photo',
        'workshop_photo',
        'business_permit',
        'mechanic_certificate',
        'verification_status',
        'rejection_reason',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Otomatis tolak pengajuan verifikasi yang melebihi batas waktu SLA 7 hari.
     */
    public static function autoRejectExpired(): int
    {
        $expiredVerifications = static::with('user')
            ->where('verification_status', 'pending')
            ->where('created_at', '<=', now()->subDays(7))
            ->get();

        $count = 0;
        foreach ($expiredVerifications as $verification) {
            $verification->update([
                'verification_status' => 'rejected',
                'rejection_reason' => 'Batas waktu verifikasi berkas (SLA 7 hari) telah kadaluarsa.',
                'verified_at' => now(),
            ]);

            try {
                if ($verification->user) {
                    app(\App\Services\FcmService::class)->sendToUser(
                        $verification->user,
                        'Verifikasi Bengkel Kedaluwarsa',
                        'Pengajuan verifikasi berkas bengkel telah kadaluarsa karena melebihi batas waktu SLA 7 hari.',
                        [
                            'type' => 'verification',
                            'status' => 'rejected',
                            'verification_id' => (string) $verification->id,
                            'reason' => 'Batas waktu verifikasi berkas (SLA 7 hari) telah kadaluarsa.',
                        ]
                    );
                }
            } catch (\Throwable $e) {
                // Abaikan kesalahan kirim push FCM agar proses tetap selesai
            }

            $count++;
        }

        return $count;
    }
}
