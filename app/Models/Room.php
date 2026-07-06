<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Room extends Model
{
    protected $fillable = [
        'nomor_kamar',
        'harga',
        'fasilitas',
        'foto',
        'status'
    ];
}
