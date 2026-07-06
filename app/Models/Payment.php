<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'tenant_id', 
        'bulan', 
        'jumlah', 
        'status', 
        'tanggal_bayar', 
        'bukti_pembayaran'
    ];
}
