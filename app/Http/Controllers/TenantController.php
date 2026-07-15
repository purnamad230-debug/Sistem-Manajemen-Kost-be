<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Schema;

class TenantController extends Controller
{
    // Menampilkan daftar penghuni
    public function index()
    {
        try {
            // Menggunakan DB Query Builder langsung ke tabel agar kebal dari crash relasi Eloquent
            $tenantsData = DB::table('tenants')->get();

            $mappedTenants = $tenantsData->map(function($tenant) {
                // 1. Deteksi ID User secara dinamis (user_id vs id_user)
                $userId = $tenant->user_id ?? $tenant->id_user ?? null;
                $user = $userId ? DB::table('users')->where('id', $userId)->first() : null;

                // 2. Deteksi ID Kamar secara dinamis (room_id vs id_kamar)
                $roomId = $tenant->room_id ?? $tenant->id_kamar ?? null;
                $room = $roomId ? DB::table('rooms')->where('id', $roomId)->first() : null;

                return [
                    'id'            => $tenant->id,
                    'user_id'       => $userId,
                    'room_id'       => $roomId,
                    // Deteksi nama: cek kolom tabel tenants dulu, jika kosong ambil dari tabel users
                    'nama_lengkap'  => $tenant->nama_lengkap ?? $tenant->nama ?? ($user ? $user->name : 'Tanpa Nama'),
                    'tanggal_masuk' => $tenant->tanggal_masuk ?? $tenant->tgl_masuk ?? '-',
                    'no_hp'         => $tenant->no_hp ?? $tenant->no_whatsapp ?? $tenant->telepon ?? '-',
                    'asal_daerah'   => $tenant->asal_daerah ?? $tenant->asal ?? '-',
                    'created_at'    => $tenant->created_at ?? null,
                    'updated_at'    => $tenant->updated_at ?? null,

                    // Struktur objek relasi tiruan agar React bisa membaca properti .user atau .room tanpa error
                    'user' => $user ? [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email
                    ] : null,

                    'room' => $room ? [
                        'id' => $room->id,
                        'nomor_kamar' => $room->nomor_kamar ?? $room->no_kamar ?? 'Ada',
                        'status' => $room->status ?? 'terisi'
                    ] : null,
                ];
            });

            return response()->json([
                'status' => 'success',
                'data' => $mappedTenants
            ], 200)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, Accept');

        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Gagal memuat data penghuni: ' . $e->getMessage(),
                'data'    => []
            ], 500)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173');
        }
    }

    // Ketika Admin Klik "+ Simpan & Daftarkan Penghuni Baru"
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nama_lengkap'  => 'required|string|max:255',
            'email'         => 'required|email',
            'room_id'       => 'required',
            'no_hp'         => 'required|string',
            'asal_daerah'   => 'required|string',
            'tanggal_masuk' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi gagal',
                'errors' => $validator->errors()
            ], 400)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, Accept');
        }

        DB::beginTransaction();

        try {
            // 1. Pembuatan / pencarian akun login User penghuni
            $user = User::where('email', $request->email)->first();
            if (!$user) {
                $user = User::create([
                    'name' => $request->nama_lengkap,
                    'email' => $request->email,
                    'password' => bcrypt('password123'),
                    'role' => 'penghuni'
                ]);
            }

            // 2. Mapping data input berdasarkan nama kolom asli di tabel database
            $tenantData = [];

            if (Schema::hasColumn('tenants', 'user_id')) {
                $tenantData['user_id'] = $user->id;
            } else {
                $tenantData['id_user'] = $user->id;
            }

            if (Schema::hasColumn('tenants', 'room_id')) {
                $tenantData['room_id'] = $request->room_id;
            } else {
                $tenantData['id_kamar'] = $request->room_id;
            }

            if (Schema::hasColumn('tenants', 'nama_lengkap')) {
                $tenantData['nama_lengkap'] = $request->nama_lengkap;
            } elseif (Schema::hasColumn('tenants', 'nama')) {
                $tenantData['nama'] = $request->nama_lengkap;
            }

            if (Schema::hasColumn('tenants', 'tanggal_masuk')) {
                $tenantData['tanggal_masuk'] = $request->tanggal_masuk;
            } else {
                $tenantData['tgl_masuk'] = $request->tanggal_masuk;
            }

            if (Schema::hasColumn('tenants', 'no_hp')) {
                $tenantData['no_hp'] = $request->no_hp;
            } else {
                $tenantData['no_whatsapp'] = $request->no_hp;
            }

            if (Schema::hasColumn('tenants', 'asal_daerah')) {
                $tenantData['asal_daerah'] = $request->asal_daerah;
            } else {
                $tenantData['asal'] = $request->asal_daerah;
            }

            $tenantData['created_at'] = now();
            $tenantData['updated_at'] = now();

            // Insert data mentah ke database agar kebal mass-assignment error
            $tenantId = DB::table('tenants')->insertGetId($tenantData);
            $tenant = DB::table('tenants')->where('id', $tenantId)->first();

            // 3. Sinkronisasi status kamar Kelola Kamar menjadi 'terisi'
            $room = Room::find($request->room_id);
            if ($room) {
                $room->update(['status' => 'terisi']);
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Penghuni berhasil ditambahkan, Akun Login aktif (password123), dan Dashboard otomatis ter-update!',
                'data' => $tenant
            ], 201)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, Accept');

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal input data ke database: ' . $e->getMessage()
            ], 400)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173');
        }
    }
}
