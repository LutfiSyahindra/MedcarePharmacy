<?php

namespace App\Models\Menu\Penjualan;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class PenjualanPaymentCorrectionModel extends Model
{
    protected $table = 'penjualan_payment_corrections';

    protected $guarded = [];

    protected $casts = [
        'changes' => 'array',
        'shift_before' => 'array',
        'shift_after' => 'array',
    ];

    public function correctedBy()
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
