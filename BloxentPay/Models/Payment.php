<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Models;

use App\Models\Gateway;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $table = 'ext_bxpay_payments';

    protected $guarded = [];

    protected $casts = ['amount' => 'float', 'paid' => 'float', 'extra' => 'array', 'until' => 'datetime', 'looked_at' => 'datetime', 'booked_at' => 'datetime'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(Gateway::class)->withTrashed();
    }

    public function money(): string
    {
        return number_format($this->amount, 2, '.', '');
    }
}
