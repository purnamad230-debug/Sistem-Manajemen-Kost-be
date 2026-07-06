<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class ComplaintController extends Controller
{
    public function index(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json(['status' => 'error', 'message' => 'Sesi berakhir.'], 401);
            }

            // 👑 PERAN 1: JIKA YANG LOGIN ADALAH ADMIN
            // Mendeteksi kolom role bernilai admin, atau deteksi langsung via email admin Anda
            if ((isset($user->role) && $user->role === 'admin') || $user->email === 'admin@gmail.com') {

                // Admin mengambil SEMUA keluhan dan menggabungkannya dengan data users untuk tahu nama pengirimnya
                $complaints = DB::table('complaints')
                    ->leftJoin('users', 'complaints.user_id', '=', 'users.id')
                    ->select('complaints.*', 'users.name as nama_penghuni')
                    ->orderBy('complaints.id', 'desc')
                    ->get()
                    ->map(function($c) {
                        return [
                            'id' => $c->id,
                            'user_id' => $c->user_id,
                            'nama_penghuni' => $c->nama_penghuni ?? 'Penghuni Umum',
                            'judul_keluhan' => $c->judul ?? $c->judul_keluhan ?? $c->keluhan ?? '-',
                            'kategori' => $c->kategori ?? $c->kategori_keluhan ?? '-',
                            'deskripsi_keluhan' => $c->deskripsi ?? $c->deskripsi_keluhan ?? '-',
                            'status' => $c->status ?? 'proses',
                            'created_at' => $c->created_at ?? null
                        ];
                    });

                return response()->json(['status' => 'success', 'data' => $complaints], 200);
            }

            // 🚪 PERAN 2: JIKA YANG LOGIN ADALAH PENGHUNI BIASA (Dewipurnama, dll)
            $complaints = DB::table('complaints')
                ->where('user_id', $user->id)
                ->orderBy('id', 'desc')
                ->get()
                ->map(function($c) {
                    return [
                        'id' => $c->id,
                        'user_id' => $c->user_id,
                        'judul_keluhan' => $c->judul ?? $c->judul_keluhan ?? $c->keluhan ?? '-',
                        'kategori' => $c->kategori ?? $c->kategori_keluhan ?? '-',
                        'deskripsi_keluhan' => $c->deskripsi ?? $c->deskripsi_keluhan ?? '-',
                        'status' => $c->status ?? 'proses',
                        'created_at' => $c->created_at ?? null
                    ];
                });

            return response()->json(['status' => 'success', 'data' => $complaints], 200);

        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json(['status' => 'error', 'message' => 'Sesi berakhir.'], 401);
            }

            // 1. Validasi input dari React Frontend
            $validator = Validator::make($request->all(), [
                'judul_keluhan' => 'required|string|max:255',
                'kategori' => 'required|string',
                'deskripsi_keluhan' => 'nullable|string'
            ]);

            if ($validator->fails()) {
                return response()->json(['status' => 'error', 'message' => $validator->errors()->first()], 422);
            }

            // 🔑 2. CARI ID TENANT
            $tenant = DB::table('tenants')->where('user_id', $user->id)->first();

            // 🧠 3. SUSUN DATA INSERT SECARA OTOMATIS DAN ADAPTIF
            $insertData = [];

            // Isi user_id
            if (Schema::hasColumn('complaints', 'user_id')) {
                $insertData['user_id'] = $user->id;
            }

            // Mengisi tenant_id secara otomatis agar database tidak menolak
            if (Schema::hasColumn('complaints', 'tenant_id')) {
                $insertData['tenant_id'] = $tenant ? $tenant->id : 1;
            }

            // Cek Variasi Nama Kolom Judul di DB
            if (Schema::hasColumn('complaints', 'judul_keluhan')) {
                $insertData['judul_keluhan'] = $request->judul_keluhan;
            } elseif (Schema::hasColumn('complaints', 'judul')) {
                $insertData['judul'] = $request->judul_keluhan;
            } elseif (Schema::hasColumn('complaints', 'nama_keluhan')) {
                $insertData['nama_keluhan'] = $request->judul_keluhan;
            } elseif (Schema::hasColumn('complaints', 'keluhan')) {
                $insertData['keluhan'] = $request->judul_keluhan;
            }

            // Cek Variasi Nama Kolom Kategori di DB
            if (Schema::hasColumn('complaints', 'kategori')) {
                $insertData['kategori'] = $request->kategori;
            } elseif (Schema::hasColumn('complaints', 'kategori_keluhan')) {
                $insertData['kategori_keluhan'] = $request->kategori;
            }

            // Cek Variasi Nama Kolom Deskripsi di DB
            if (Schema::hasColumn('complaints', 'deskripsi_keluhan')) {
                $insertData['deskripsi_keluhan'] = $request->deskripsi_keluhan;
            } elseif (Schema::hasColumn('complaints', 'deskripsi')) {
                $insertData['deskripsi'] = $request->deskripsi_keluhan;
            } elseif (Schema::hasColumn('complaints', 'rincian')) {
                $insertData['rincian'] = $request->deskripsi_keluhan;
            }

            // Cek Kolom Status
            if (Schema::hasColumn('complaints', 'status')) {
                $insertData['status'] = 'proses';
            }

            // Cek Kolom Timestamps
            if (Schema::hasColumn('complaints', 'created_at')) {
                $insertData['created_at'] = now();
                $insertData['updated_at'] = now();
            }

            // 4. Eksekusi simpan ke database
            DB::table('complaints')->insert($insertData);

            return response()->json([
                'status' => 'success',
                'message' => 'Keluhan Anda berhasil terkirim dan disinkronisasikan ke Admin!'
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Kesalahan server saat mengirim: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Admin: Memperbarui status keluhan (proses/selesai) secara dinamis
     */
    public function update(Request $request, $id)
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json(['status' => 'error', 'message' => 'Sesi berakhir.'], 401);
            }

            // Memastikan hanya admin yang bisa memproses perubahan status ini
            if (!((isset($user->role) && $user->role === 'admin') || $user->email === 'admin@gmail.com')) {
                return response()->json(['status' => 'error', 'message' => 'Akses ditolak. Hanya admin yang dapat memproses keluhan.'], 403);
            }

            // 1. Validasi input status yang dikirim dari React
            $validator = Validator::make($request->all(), [
                'status' => 'required|string|max:50'
            ]);

            if ($validator->fails()) {
                return response()->json(['status' => 'error', 'message' => $validator->errors()->first()], 422);
            }

            // 2. Cari data keluhan berdasarkan ID
            $complaint = DB::table('complaints')->where('id', $id)->first();

            if (!$complaint) {
                return response()->json(['status' => 'error', 'message' => 'Data keluhan tidak ditemukan.'], 404);
            }

            // 3. Susun data update secara adaptif mengikuti skema kolom database Anda
            $updateData = [];

            if (Schema::hasColumn('complaints', 'status')) {
                $updateData['status'] = $request->status; // Menyimpan status baru ('selesai' atau 'proses')
            }

            if (Schema::hasColumn('complaints', 'updated_at')) {
                $updateData['updated_at'] = now();
            }

            // 4. Eksekusi pembaruan status ke database jika ada kolom status yang bisa diubah
            if (!empty($updateData)) {
                DB::table('complaints')->where('id', $id)->update($updateData);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Status keluhan berhasil diperbarui menjadi ' . $request->status . '!'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Kesalahan server saat memperbarui status: ' . $e->getMessage()
            ], 500);
        }
    }

    // =========================================================================
    // 📢 FITUR TAMBAHAN: SIARKAN PENGUMUMAN KOST (DARI ADMIN KE PENGHUNI)
    // =========================================================================

    public function storePengumuman(Request $request)
    {
        try {
            $request->validate([
                'isi_pengumuman' => 'required|string'
            ]);

            \Illuminate\Support\Facades\DB::table('announcements')->insert([
                'isi_pengumuman' => $request->isi_pengumuman,
                'created_at' => now(),
                'updated_at' => now()
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Pengumuman berhasil disiarkan ke semua penghuni!'
            ], 201);

        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function getLatestPengumuman()
    {
        try {
            $latest = \Illuminate\Support\Facades\DB::table('announcements')
                ->orderBy('id', 'desc')
                ->first();

            return response()->json([
                'status' => 'success',
                'data' => $latest
            ], 200);

        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }
}
