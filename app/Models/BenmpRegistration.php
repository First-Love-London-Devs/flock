<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BenmpRegistration extends Model
{
    public const PARTNER_LABELS = [
        'existing' => 'Already a partner',
        'new' => 'New partner',
    ];

    public const PAYMENT_MODES = ['Bank', 'Cash'];

    protected $fillable = [
        'gathering_service',
        'full_name',
        'partner_status',
        'telephone_number',
        'whatsapp_number',
        'monthly_amount',
        'mode_of_payment',
    ];

    protected $casts = [
        'monthly_amount' => 'decimal:2',
    ];

    /** "25" rather than "25.00", "12.5" rather than "12.50". */
    public function getAmountLabelAttribute(): string
    {
        $amount = (string) $this->monthly_amount;

        return str_contains($amount, '.') ? rtrim(rtrim($amount, '0'), '.') : $amount;
    }
}
