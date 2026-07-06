<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    use HasFactory;

    // Pastikan semua kolom yang di-input lewat form React terdaftar di sini
    protected $fillable = [
        'user_id',
        'room_id',
        'tanggal_masuk',
        'no_hp',
        'asal_daerah',
    ];

    // 🔥 RELASI UTAMA 1: Menghubungkan tenant ke tabel users
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // 🔥 RELASI UTAMA 2: Menghubungkan tenant ke tabel rooms (Kamar)
    public function room()
    {
        return $this->belongsTo(Room::class, 'room_id');
    }
}