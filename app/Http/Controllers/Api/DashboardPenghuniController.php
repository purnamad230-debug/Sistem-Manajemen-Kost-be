<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardPenghuniController extends Controller
{
    public function index(Request $request)
    {
        try {
            // 1. Ambil user yang sedang login lewat Token Sanctum secara otomatis
            $user = $request->user();

            if (!$user) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Sesi login tidak valid atau token kedaluwarsa.'
                ], 401);
            }

            // TARIK 1 pengumuman kost terbaru secara aman agar langsung muncul di sisi React Penghuni
            $latestAnnouncement = '-';
            if (Schema::hasTable('announcements')) {
                $announcementData = DB::table('announcements')
                    ->orderBy('id', 'desc')
                    ->first();
                if ($announcementData) {
                    $latestAnnouncement = $announcementData->isi_pengumuman;
                }
            }

            // 2. Cari data di tabel tenants berdasarkan user_id yang cocok
            $tenant = DB::table('tenants')->where('user_id', $user->id)->first();

            // KONDISI A: Jika user terdaftar tapi data hunian di tabel tenants belum di-set oleh admin
            if (!$tenant) {
                return response()->json([
                    'status' => 'success',
                    'data' => [
                        'user' => [
                            'name'  => $user->name,
                            'email' => $user->email
                        ],
                        'kost' => [
                            'nomor_kamar'   => 'Belum Diatur',
                            'tanggal_masuk' => '-',
                            'no_hp'         => '-',
                            'asal_daerah'   => '-',
                            'tagihan'       => 'Rp 0',
                            'jatuh_tempo'   => '-',
                            'status_pengingat' => 'Lunas',
                            'pesan_pengingat'  => 'Belum ada tagihan aktif untuk hunian Anda.'
                        ],
                        'payments' => [],
                        'complaints' => [],
                        'pengumuman' => $latestAnnouncement
                    ]
                ], 200);
            }

            // 3. Ambil data kamar secara dinamis dari tabel 'rooms'
            $room = null;
            if (isset($tenant->room_id) && $tenant->room_id) {
                $room = DB::table('rooms')->where('id', $tenant->room_id)->first();
            }

            // Tentukan nominal tagihan bulanan
            $nominalTagihan = 0;
            if ($room) {
                $nominalTagihan = $room->harga ?? $room->harga_kamar ?? $room->price ?? 0;
            }

            // 🧾 4. QUERY RIWAYAT PEMBAYARAN & DETEKSI BULAN TERAKHIR
            $payments = [];
            $sudahLunasBulanIni = false;

            $namaBulanIndo = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"];
            $bulanSekarang = $namaBulanIndo[(int)date('m') - 1]; // Hasilnya "Juli" sesuai waktu server saat ini

            if (Schema::hasTable('payments')) {
                $paymentsQuery = DB::table('payments')->orderBy('id', 'desc');

                if (Schema::hasColumn('payments', 'user_id')) {
                    $paymentsQuery->where('user_id', $user->id);
                } elseif (isset($tenant->id) && Schema::hasColumn('payments', 'tenant_id')) {
                    $paymentsQuery->where('tenant_id', $tenant->id);
                }

                $paymentsData = $paymentsQuery->get();

                if ($paymentsData->isNotEmpty()) {
                    // Logika Adaptif: Ambil baris pembayaran teratas (terbaru) untuk cek status bulan ini
                    $pembayaranTerakhir = $paymentsData->first();
                    $statusTerakhir = strtolower($pembayaranTerakhir->status ?? '');
                    $bulanTerakhirDiDB = $pembayaranTerakhir->bulan ?? $pembayaranTerakhir->bulan_bayar ?? '';

                    // Dianggap lunas bulan ini jika transaksi terbaru berstatus lunas DAN mencantumkan nama bulan sekarang
                    if (in_array($statusTerakhir, ['lunas', 'success', 'sukses']) &&
                        str_contains(strtolower($bulanTerakhirDiDB), strtolower($bulanSekarang))) {
                        $sudahLunasBulanIni = true;
                    }

                    $payments = $paymentsData->map(function($p) {
                        return [
                            'bulan_bayar' => $p->bulan ?? $p->bulan_bayar ?? $p->tanggal_bayar ?? '-',
                            'jumlah_bayar' => 'Rp ' . number_format((int)($p->jumlah_bayar ?? $p->nominal ?? $p->jumlah ?? 0), 0, ',', '.'),
                            'status' => $p->status ?? 'pending'
                        ];
                    })->toArray();
                }
            }

            // 🧠 5. EVALUASI BANNER STATUS PENGINGAT (SINKRON DENGAN DATA TANGGAL)
            $hariIni = (int)date('d');

            if ($sudahLunasBulanIni || (int)$nominalTagihan === 0) {
                $statusPengingat = 'Lunas'; // React akan merender warna hijau manis 🎉
                $pesanPengingat = "🎉 Terima kasih! Pembayaran kos Anda untuk bulan {$bulanSekarang} telah lunas terverifikasi.";
            } else {
                // Jika belum ada record lunas untuk bulan "Juli", periksa rentang tanggal jatuh tempo
                if ($hariIni >= 1 && $hariIni <= 4) {
                    $statusPengingat = 'Aman'; // Banner kuning/orange pengingat normal
                    $pesanPengingat = "⏳ Tagihan bulan {$bulanSekarang} sudah tersedia. Batas waktu pembayaran tersisa " . (5 - $hariIni) . " hari lagi.";
                } elseif ($hariIni == 5) {
                    $statusPengingat = 'Jatuh Tempo';
                    $pesanPengingat = '⏳ Hari ini adalah batas akhir pembayaran kost Anda. Mohon segera melunasi tagihan.';
                } else {
                    // Jika hari ini > 5 (Seperti sekarang tanggal 6) dan belum bayar Juli, maka berikan alert merah
                    $statusPengingat = 'Terlambat';
                    $pesanPengingat = "🛑 Tagihan Anda untuk bulan {$bulanSekarang} telah melewati batas jatuh tempo (Tanggal 5). Harap segera lakukan pembayaran.";
                }
            }

            // 🛠️ 6. QUERY RIWAYAT KELUHAN (SUPER AMAN DAN KEBAL ERROR)
            $complaints = [];
            if (Schema::hasTable('complaints')) {
                $complaints = DB::table('complaints')
                    ->where('user_id', $user->id)
                    ->orderBy('id', 'desc')
                    ->get()
                    ->map(function($c) {
                        return [
                            'judul_keluhan' => $c->judul ?? $c->judul_keluhan ?? $c->keluhan ?? '-',
                            'kategori'      => $c->kategori ?? $c->kategori_keluhan ?? '-',
                            'status'        => $c->status ?? 'proses'
                        ];
                    })->toArray();
            }

            // 7. Kirim bungkusan data murni ke React Frontend
            return response()->json([
                'status' => 'success',
                'data' => [
                    'user' => [
                        'name'  => $user->name,
                        'email' => $user->email
                    ],
                    'kost' => [
                        'nomor_kamar'   => $room ? ($room->nomor_kamar ?? $room->no_kamar ?? 'Ada') : 'Belum Set',
                        'tanggal_masuk' => $tenant->tanggal_masuk ?? '-',
                        'no_hp'         => $tenant->no_hp ?? '-',
                        'asal_daerah'   => $tenant->asal_daerah ?? '-',
                        'tagihan'       => 'Rp ' . number_format((int)$nominalTagihan, 0, ',', '.'),
                        'jatuh_tempo'   => 'Tanggal 05 Setiap Bulan',
                        'status_pengingat' => $statusPengingat,
                        'pesan_pengingat'  => $pesanPengingat
                    ],
                    'payments' => $payments,
                    'complaints' => $complaints,
                    'pengumuman' => $latestAnnouncement
                ]
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kendala sistem: ' . $e->getMessage()
            ], 500);
        }
    }
}
