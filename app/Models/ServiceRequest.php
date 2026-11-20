<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ServiceRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'service_code',
        'user_id',
        'mitra_id',
        'vehicle_id',
        'problem_type',
        'problem_description',
        'problem_photo',
        'diagnosis',
        'inspection_photo',
        'pickup_address',
        'pickup_latitude',
        'pickup_longitude',
        'call_fee',
        'service_fee',
        'total_amount',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'pickup_latitude' => 'float',
            'pickup_longitude' => 'float',
            'call_fee' => 'decimal:2',
            'service_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function mitra()
    {
        return $this->belongsTo(User::class, 'mitra_id');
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
