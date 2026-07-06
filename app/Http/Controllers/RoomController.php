<?php

namespace App\Http\Controllers;

use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\JsonResponse;

class RoomController extends Controller
{
    // 1. Mengambil data kamar (Sesuai dengan filter status & order dari React)
    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status');

        if ($status) {
            $rooms = Room::where('status', strtolower($status))->orderBy('nomor_kamar', 'asc')->get();
        } else {
            $rooms = Room::orderBy('nomor_kamar', 'asc')->get();
        }

        return response()->json([
            'status'  => 'success',
            'success' => true,
            'message' => 'Daftar kamar kost berhasil diambil',
            'data'    => $rooms
        ], 200)
        ->header('Access-Control-Allow-Origin', 'http://localhost:5173')
        ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
    }

    // 🔥 1.5 BARU: MENGAMBIL KAMAR KOSONG SAJA (Untuk Dropdown Form Penghuni Baru)
    public function getAvailableRooms(): JsonResponse
    {
        $rooms = Room::whereRaw('LOWER(status) = ?', ['kosong'])->orderBy('nomor_kamar', 'asc')->get();
        
        return response()->json([
            'status'  => 'success',
            'success' => true,
            'message' => 'Daftar kamar kosong berhasil diambil',
            'data'    => $rooms
        ], 200)
        ->header('Access-Control-Allow-Origin', 'http://localhost:5173')
        ->header('Access-Control-Allow-Methods', 'GET, OPTIONS')
        ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, Accept');
    }

    // 2. MENYIMPAN DATA KAMAR BARU (Mendukung key 'foto' dari FormData React Anda)
    public function store(Request $request): JsonResponse
    {
        // Validasi input
        $request->validate([
            'nomor_kamar' => 'required|unique:rooms,nomor_kamar',
            'harga'       => 'required|numeric',
            'fasilitas'   => 'required',
        ]);

        $namaFoto = null;

        // Mendeteksi 'foto' dari React
        if ($request->hasFile('foto')) {
            $file = $request->file('foto');
            $namaFoto = 'room_' . $request->nomor_kamar . '_' . time() . '.' . $file->getClientOriginalExtension();
            $file->storeAs('rooms', $namaFoto, 'public'); // Masuk ke storage/app/public/rooms
        }

        // Paksa status menjadi huruf kecil sesuai ENUM database
        $statusInput = 'kosong';
        if ($request->has('status')) {
            $rawStatus = strtolower($request->status);
            if (str_contains($rawStatus, 'terisi')) {
                $statusInput = 'terisi';
            } elseif (str_contains($rawStatus, 'maintenance')) {
                $statusInput = 'maintenance';
            }
        }

        // Simpan permanen ke MySQL
        $room = Room::create([
            'nomor_kamar' => $request->nomor_kamar,
            'harga'       => $request->harga,
            'fasilitas'   => $request->fasilitas,
            'status'      => $statusInput,
            'foto'        => $namaFoto
        ]);

        return response()->json([
            'status'  => 'success',
            'success' => true,
            'message' => 'Kamar baru berhasil ditambahkan!',
            'data'    => $room
        ], 201)
        ->header('Access-Control-Allow-Origin', 'http://localhost:5173')
        ->header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
    }

    // 3. MEMPERBARUI DATA KAMAR (Fungsi Edit yang dicari React)
    public function update(Request $request, $id): JsonResponse
    {
        $room = Room::find($id);

        if (!$room) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Data kamar tidak ditemukan.'
            ], 404);
        }

        // Validasi edit (Nomor kamar boleh sama dengan dirinya sendiri, tapi tidak boleh kembar dengan unit lain)
        $request->validate([
            'nomor_kamar' => 'required|unique:rooms,nomor_kamar,' . $id,
            'harga'       => 'required|numeric',
            'fasilitas'   => 'required',
        ]);

        $namaFoto = $room->foto; // Gunakan foto lama sebagai default

        // Jika user mengunggah foto baru saat mengedit
        if ($request->hasFile('foto')) {
            // Hapus foto lama di storage jika ada agar menghemat ruang
            if ($room->foto && Storage::disk('public')->exists('rooms/' . $room->foto)) {
                Storage::disk('public')->delete('rooms/' . $room->foto);
            }

            // Simpan foto baru
            $file = $request->file('foto');
            $namaFoto = 'room_' . $request->nomor_kamar . '_' . time() . '.' . $file->getClientOriginalExtension();
            $file->storeAs('rooms', $namaFoto, 'public');
        }

        // Jalankan update ke MySQL
        $room->update([
            'nomor_kamar' => $request->nomor_kamar,
            'harga'       => $request->harga,
            'fasilitas'   => $request->fasilitas,
            'status'      => strtolower($request->status ?? $room->status),
            'foto'        => $namaFoto
        ]);

        return response()->json([
            'status'  => 'success',
            'success' => true,
            'message' => 'Spesifikasi kamar berhasil diperbarui!',
            'data'    => $room
        ], 200)
        ->header('Access-Control-Allow-Origin', 'http://localhost:5173')
        ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
    }

    // 4. MENGHAPUS UNIT KAMAR
    public function destroy($id): JsonResponse
    {
        $room = Room::find($id);

        if (!$room) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Data kamar tidak ditemukan.'
            ], 404);
        }

        // Hapus file gambar dari folder storage jika ada
        if ($room->foto && Storage::disk('public')->exists('rooms/' . $room->foto)) {
            Storage::disk('public')->delete('rooms/' . $room->foto);
        }

        $room->delete();

        return response()->json([
            'status'  => 'success',
            'success' => true,
            'message' => 'Unit kamar berhasil dihapus dari sistem.'
        ], 200)
        ->header('Access-Control-Allow-Origin', 'http://localhost:5173')
        ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
    }
}