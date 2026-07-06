<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Room;

class RoomSeeder extends Seeder
{
    public function run(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $nomorKamar = 'A' . str_pad($i, 2, '0', STR_PAD_LEFT);

            Room::create([
                'nomor_kamar' => $nomorKamar,
                'harga'       => 1200000, 
                'fasilitas'   => 'AC, Kamar Mandi Dalam, Kasur Springbed, Lemari Pakaian, Wi-Fi',
                'status'      => 'kosong', // 🔥 DISESUAIKAN: Pakai huruf kecil sesuai enum migration
                'foto'        => null      // 🔥 DISESUAIKAN: Nama kolom diganti dari 'gambar' menjadi 'foto'
            ]);
        }
    }
}