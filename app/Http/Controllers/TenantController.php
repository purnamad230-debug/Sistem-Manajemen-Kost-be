<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TenantController extends Controller
{
    // Menampilkan daftar penghuni
    public function index()
    {
        try {
            // 1. Coba ambil data dengan relasi standard bawaan Laravel
            $tenants = Tenant::with(['user', 'room'])->get();
            
            return response()->json([
                'status' => 'success',
                'data' => $tenants
            ], 200)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, Accept');

        } catch (\Exception $e) {
            
            // 2. 🔥 JALUR PENYELAMAT: Jika relasi di atas gagal/crash karena struktur DB tidak cocok,
            // kita ambil data mentahnya dan gabungkan secara manual tanpa membuat Laravel crash!
            $tenants = Tenant::all();
            
            $dataPenyelamat = $tenants->map(function($tenant) {
                // Cari data user & room secara mandiri berdasarkan ID yang ada
                $user = \App\Models\User::find($tenant->user_id ?? $tenant->id_user ?? null);
                $room = \App\Models\Room::find($tenant->room_id ?? $tenant->id_kamar ?? null);
                
                return [
                    'id'            => $tenant->id,
                    'user_id'       => $tenant->user_id ?? $tenant->id_user,
                    'room_id'       => $tenant->room_id ?? $tenant->id_kamar,
                    'nama_lengkap'  => $tenant->nama_lengkap ?? ($user ? $user->name : ''),
                    'tanggal_masuk' => $tenant->tanggal_masuk,
                    'no_hp'         => $tenant->no_hp,
                    'asal_daerah'   => $tenant->asal_daerah,
                    'created_at'    => $tenant->created_at,
                    'updated_at'    => $tenant->updated_at,
                    // Buat struktur tiruan yang mirip agar React tidak ikut error
                    'user' => $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email] : null,
                    'room' => $room ? ['id' => $room->id, 'nomor_kamar' => $room->nomor_kamar, 'status' => $room->status] : null,
                ];
            });

            return response()->json([
                'status'  => 'success',
                'message' => 'Sistem mendeteksi ketidakcocokan relasi DB, penggabungan manual aktif.',
                'data'    => $dataPenyelamat
            ], 200)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, Accept');
        }
    }

    // Ketika Admin Klik "+ Simpan & Daftarkan Penghuni"
    public function store(Request $request)
    {
        // PENGAMAN 1: Menggunakan Validator manual agar jika gagal validasi, 
        // ia mengembalikan response JSON 400 bersih dan TIDAK mementalkan CORS (Error 500)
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
            // 1. Amankan pembuatan akun User (Gunakan firstOrCreate agar tidak crash jika email sudah ada)
            $user = User::where('email', $request->email)->first();
            if (!$user) {
                $user = User::create([
                    'name' => $request->nama_lengkap,
                    'email' => $request->email,
                    // 🔥 DI SINI PASSWORD OTOMATIS DIINPUT: Penghuni bisa login pakai password ini!
                    'password' => bcrypt('password123'), 
                    'role' => 'penghuni'
                ]);
            }

            // 2. Masukkan data ke tabel tenants dengan deteksi nama kolom otomatis (user_id vs id_user)
            $tenant = new Tenant();
            
            if (\Schema::hasColumn('tenants', 'user_id')) {
                $tenant->user_id = $user->id;
            } else {
                $tenant->id_user = $user->id;
            }

            if (\Schema::hasColumn('tenants', 'room_id')) {
                $tenant->room_id = $request->room_id;
            } else {
                $tenant->id_kamar = $request->room_id;
            }

            // Memastikan nama lengkap tersimpan dengan aman di tabel tenant
            if (\Schema::hasColumn('tenants', 'nama_lengkap')) {
                $tenant->nama_lengkap = $request->nama_lengkap;
            }

            $tenant->tanggal_masuk = $request->tanggal_masuk;
            $tenant->no_hp         = $request->no_hp;
            $tenant->asal_daerah   = $request->asal_daerah;
            $tenant->save();

            // 3. 🔥 SINKRONISASI KAMAR KE KELOLA KAMAR & DASHBOARD: Set status jadi 'terisi'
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
            
            // PENGAMAN 2: Tangkap error database apa pun ke JSON status 400 (Lolos CORS)
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal input data ke database: ' . $e->getMessage()
            ], 400)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, Accept');
        }
    }
}