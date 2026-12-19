<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TopupPayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id', 'order_id', 'amount', 'payment_provider',
        'payment_method', 'virtual_account', 'status', 'expired_at',
        'paid_at', 'provider_response', 'error_message',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'expired_at' => 'datetime',
        'paid_at' => 'datetime',
        'provider_response' => 'array',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }
}
