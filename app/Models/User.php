<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'phone',
        'profile_photo',
        'workshop_name',
        'workshop_address',
        'latitude',
        'longitude',
        'is_active',
        'suspend_reason',
        'suspended_by',
        'suspended_at',
        'is_online',
        'fcm_token',
        'notifications_read_at',
        'bank_name',
        'bank_account_number',
        'bank_account_holder',
        'qris_image',
        'operational_hours',
        'emergency_24h',
        'description',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'notifications_read_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_online' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'operational_hours' => 'array',
            'emergency_24h' => 'boolean',
        ];
    }

    public function vehicles()
    {
        return $this->hasMany(Vehicle::class);
    }

    public function verifications()
    {
        return $this->hasMany(Verification::class);
    }

    public function latestVerification()
    {
        return $this->hasOne(Verification::class)->latestOfMany();
    }

    public function serviceRequestsAsUser()
    {
        return $this->hasMany(ServiceRequest::class, 'user_id');
    }

    public function serviceRequestsAsMitra()
    {
        return $this->hasMany(ServiceRequest::class, 'mitra_id');
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

}
