<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\Tenant;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Exception;

class DashboardController extends Controller
{
    public function getAdminStats(): JsonResponse
    {
        $totalKamar = 0;
        $kamarKosong = 0;
        $kamarTerisi = 0;
        $kamarMaintenance = 0;
        $totalPenghuni = 0;
        $pemasukanBulanIni = 0;

        try {
            $totalKamar = Room::count();
            $kamarKosong = Room::whereRaw('LOWER(status) = ?', ['kosong'])->count();
            $kamarTerisi = Room::whereRaw('LOWER(status) = ?', ['terisi'])->count();
            $kamarMaintenance = Room::whereRaw('LOWER(status) = ?', ['maintenance'])->count();
        } catch (Exception $e) {}

        try {
            $totalPenghuni = Tenant::count();
        } catch (Exception $e) {}

        try {
            $pemasukanBulanIni = Payment::whereIn('status', ['Lunas', 'lunas'])
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->sum('jumlah');
        } catch (Exception $e) {}

        return response()->json([
            'status'  => 'success',
            'success' => true,
            'data'    => [
                'total_kamar'         => (int)$totalKamar,
                'kamar_kosong'        => (int)$kamarKosong,
                'kamar_terisi'        => (int)$kamarTerisi,
                'kamar_maintenance'   => (int)$kamarMaintenance,
                'total_kapasitas'     => (int)$totalKamar,
                'dalam_perbaikan'     => (int)$kamarMaintenance,
                'total_penghuni'      => (int)$totalPenghuni,
                'pemasukan_bulan_ini' => (float)$pemasukanBulanIni
            ]
        ], 200)
        ->header('Access-Control-Allow-Origin', 'http://localhost:5173')
        ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS')
        ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, Accept');
    }

    // =========================================================================
    // 🏠 LOGIKA BARU: DASHBOARD DINAMIS UNTUK PENGHUNI (USER)
    // =========================================================================
    public function getPenghuniDashboard(Request $request): JsonResponse
    {
        try {
            $user = $request->user(); // Mengambil user yang sedang login via Sanctum Token

            // 1. Ambil data pengumuman terbaru
            $latestPengumuman = DB::table('announcements')->orderBy('id', 'desc')->first();
            $isiPengumuman = $latestPengumuman ? $latestPengumuman->isi_pengumuman : 'Belum ada pengumuman baru.';

            // 2. Ambil data kamar & profil kos penghuni
            // (Sesuaikan relasi model atau field tabel Anda jika berbeda)
            $tenant = Tenant::where('user_id', $user->id)->first();
            $room = $tenant ? Room::find($tenant->room_id) : null;

            // 3. Ambil riwayat transaksi pembayaran penghuni
            $payments = Payment::where('tenant_id', $tenant->id ?? 0)
                ->orderBy('id', 'desc')
                ->get()
                ->map(function ($p) {
                    return [
                        'bulan_bayar' => $p->bulan_tagihan ?? $p->created_at->format('F'),
                        'jumlah_bayar' => 'Rp ' . number_format($p->jumlah ?? 0, 0, ',', '.'), // atau sesuaikan format uang Anda
                        'status' => strtolower($p->status)
                    ];
                });

            // 4. 🧠 HITUNG STATUS PENGINGAT TAGIHAN SECARA DINAMIS
            $hariIni = now()->day; // Mengambil tanggal hari ini (1 - 31)
            $namaBulanIndo = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"];
            $bulanSekarang = $namaBulanIndo[now()->month - 1];

            // Cek apakah ada record pembayaran lunas untuk bulan berjalan ini
            $sudahLunasBulanIni = Payment::where('tenant_id', $tenant->id ?? 0)
                ->whereIn('status', ['Lunas', 'lunas', 'success'])
                ->where(function($query) use ($bulanSekarang) {
                    $query->whereMonth('created_at', now()->month)
                          ->orWhere('bulan_tagihan', 'like', '%' . $bulanSekarang . '%');
                })
                ->exists();

            if ($sudahLunasBulanIni) {
                $statusPengingat = 'Lunas';
                $pesanPengingat = "Terima kasih, pembayaran kos Anda untuk bulan {$bulanSekarang} telah diverifikasi. Tetap jaga kenyamanan kamar Anda!";
            } elseif ($hariIni > 5) {
                $statusPengingat = 'Terlambat';
                $pesanPengingat = "Tagihan Anda untuk bulan {$bulanSekarang} telah melewati batas jatuh tempo (Tanggal 5). Harap segera lakukan pembayaran.";
            } else {
                $statusPengingat = 'Aman'; // Belum bayar tetapi masih awal bulan (Tanggal 1-5)
                $pesanPengingat = "Tagihan bulan {$bulanSekarang} sudah tersedia. Batas jatuh tempo pembayaran adalah tanggal 05.";
            }

            // 5. Kembalikan struktur payload yang diminta oleh DashboardUser.jsx Anda
            return response()->json([
                'status' => 'success',
                'data' => [
                    'user' => [
                        'name' => $user->name,
                        'email' => $user->email
                    ],
                    'pengumuman' => $isiPengumuman,
                    'kost' => [
                        'nomor_kamar' => $room ? $room->nomor_kamar : 'Belum Set',
                        'tanggal_masuk' => $tenant ? \Carbon\Carbon::parse($tenant->tanggal_masuk)->format('Y-m-d') : '-',
                        'tagihan' => $room ? 'Rp ' . number_format($room->harga ?? 500000, 0, ',', '.') : 'Rp 0',
                        'jatuh_tempo' => 'Tanggal 05 Setiap Bulan',
                        'no_hp' => $tenant->no_hp ?? '-',
                        'asal_daerah' => $tenant->asal ?? '-',
                        'status_pengingat' => $statusPengingat,
                        'pesan_pengingat' => $pesanPengingat
                    ],
                    'payments' => $payments,
                    'complaints' => DB::table('complaints')->where('tenant_id', $tenant->id ?? 0)->get() // Sesuaikan tabel keluhan Anda
                ]
            ], 200)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173');

        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173');
        }
    }

    // =========================================================================
    // 📢 FITUR SIARKAN PENGUMUMAN KOST (DARI ADMIN KE PENGHUNI)
    // =========================================================================

    public function storePengumuman(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'isi_pengumuman' => 'required|string'
            ]);

            DB::table('announcements')->insert([
                'isi_pengumuman' => $request->isi_pengumuman,
                'created_at' => now(),
                'updated_at' => now()
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Pengumuman berhasil disiarkan ke semua penghuni!'
            ], 201)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173');

        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173');
        }
    }

    public function getLatestPengumuman(): JsonResponse
    {
        try {
            $latest = DB::table('announcements')
                ->orderBy('id', 'desc')
                ->first();

            return response()->json([
                'status' => 'success',
                'data' => $latest
            ], 200)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173');

        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500)
            ->header('Access-Control-Allow-Origin', 'http://localhost:5173');
        }
    }
}
