<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ServiceRequest extends Model
{
    use HasFactory;

    /**
     * Durasi prioritas eksklusif (detik) untuk bengkel pilihan pelanggan sebelum
     * pesanan otomatis di-broadcast ke semua mitra terdekat yang daring.
     */
    public const PREFERRED_MITRA_EXCLUSIVE_SECONDS = 55;

    protected $fillable = [
        'service_code',
        'user_id',
        'mitra_id',
        'preferred_mitra_id',
        'vehicle_id',
        'problem_type',
        'problem_description',
        'problem_photo',
        'diagnosis',
        'inspection_photo',
        'inspection_photos',
        'pickup_address',
        'pickup_latitude',
        'pickup_longitude',
        'call_fee',
        'service_fee',
        'total_amount',
        'cancellation_reason',
    ];

    protected $appends = [
        'inspection_photo_urls',
    ];

    protected function casts(): array
    {
        return [
            'preferred_mitra_id' => 'integer',
            'pickup_latitude' => 'float',
            'pickup_longitude' => 'float',
            'call_fee' => 'decimal:2',
            'service_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    public function getInspectionPhotosAttribute($value): array
    {
        $decoded = is_array($value)
            ? $value
            : (is_string($value) && $value !== '' ? json_decode($value, true) : null);

        if (is_array($decoded) && ! empty($decoded)) {
            return array_values(array_filter(array_map('strval', $decoded), fn ($p) => trim($p) !== ''));
        }

        $single = $this->attributes['inspection_photo'] ?? null;
        if (is_string($single) && trim($single) !== '') {
            return [$single];
        }

        return [];
    }

    public function setInspectionPhotosAttribute($value): void
    {
        if ($value === null) {
            $this->attributes['inspection_photos'] = null;

            return;
        }

        $list = is_array($value)
            ? array_values(array_filter(array_map('strval', $value), fn ($p) => trim($p) !== ''))
            : [];

        $this->attributes['inspection_photos'] = empty($list) ? null : json_encode($list);
    }

    public function getInspectionPhotoUrlsAttribute(): array
    {
        return array_map(function (string $path): string {
            if (preg_match('/^https?:\/\//i', $path)) {
                return $path;
            }

            return Storage::disk('public')->url($path);
        }, $this->inspection_photos);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function mitra()
    {
        return $this->belongsTo(User::class, 'mitra_id');
    }

    public function preferredMitra()
    {
        return $this->belongsTo(User::class, 'preferred_mitra_id');
    }

    /**
     * Menentukan apakah penawaran eksklusif ke bengkel pilihan masih aktif.
     * Otomatis fallback ke broadcast apabila bengkel pilihan menolak, offline,
     * nonaktif/belum terverifikasi, atau melewati batas waktu prioritas.
     *
     * @param  array<int, int|string>  $declinedMitraIds
     */
    public function isPreferredMitraExclusiveActive(array $declinedMitraIds = []): bool
    {
        if ($this->preferred_mitra_id === null) {
            return false;
        }

        if (in_array((int) $this->preferred_mitra_id, array_map('intval', $declinedMitraIds), true)) {
            return false;
        }

        $preferred = $this->relationLoaded('preferredMitra')
            ? $this->preferredMitra
            : $this->preferredMitra()->with('latestVerification')->first();

        if (
            ! $preferred ||
            ! $preferred->is_active ||
            ! $preferred->is_online ||
            $preferred->latestVerification?->verification_status !== 'approved'
        ) {
            return false;
        }

        if (! $this->created_at) {
            return false;
        }

        return now()->lessThan(
            $this->created_at->copy()->addSeconds(self::PREFERRED_MITRA_EXCLUSIVE_SECONDS)
        );
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function serviceItems()
    {
        return $this->hasMany(ServiceItem::class);
    }

    public function statusLogs()
    {
        return $this->hasMany(ServiceStatusLog::class)->orderBy('status_at', 'asc');
    }

    public function activeStatusLog()
    {
        return $this->hasOne(ServiceStatusLog::class)->where('is_active', true);
    }

    public function payment()
    {
        return $this->hasOne(Payment::class);
    }

    public function review()
    {
        return $this->hasOne(Review::class);
    }

    public function messages()
    {
        return $this->hasMany(OrderMessage::class);
    }

    public function latestMessage()
    {
        return $this->hasOne(OrderMessage::class)->latestOfMany();
    }
}
