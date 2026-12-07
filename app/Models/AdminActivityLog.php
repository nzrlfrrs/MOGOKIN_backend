<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminActivityLog extends Model
{
    public const UPDATED_AT = null;

    public const ACTION_LABELS = [
        'verification.approved' => 'Setujui Verifikasi Bengkel',
        'verification.rejected' => 'Tolak Verifikasi Bengkel',
        'user.suspended' => 'Suspend Akun Pengguna',
        'user.activated' => 'Aktifkan Akun Pengguna',
        'user.deleted' => 'Hapus Akun Pengguna',
        'commission.generated' => 'Sinkron Rekap Komisi Bulanan',
        'commission.approved' => 'Verifikasi Lunas Tagihan Komisi',
        'commission.rejected' => 'Tolak Bukti Setor Komisi',
        'pricing.updated' => 'Perbarui Tarif Panggilan Jarak',
        'app_release.published' => 'Publikasi Rilis APK Mobile',
        'app_release.cleared' => 'Hapus Berkas APK Rilis Mobile',
    ];

    protected $fillable = [
        'admin_id',
        'action',
        'target_type',
        'target_id',
        'target_label',
        'metadata',
        'ip_address',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public static function labelFor(string $action): string
    {
        return self::ACTION_LABELS[$action] ?? $action;
    }

    public static function record(
        string $action,
        string $targetType,
        ?int $targetId,
        string $targetLabel,
        array $metadata = [],
        ?Request $request = null,
        ?int $adminId = null,
    ): self {
        $req = $request ?? request();

        return self::create([
            'admin_id' => $adminId ?? Auth::id(),
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'target_label' => $targetLabel,
            'metadata' => empty($metadata) ? null : $metadata,
            'ip_address' => $req?->ip(),
            'created_at' => now(),
        ]);
    }
}
