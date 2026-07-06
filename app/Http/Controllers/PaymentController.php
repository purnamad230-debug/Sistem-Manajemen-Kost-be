<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PaymentController extends Controller
{
    // =========================================================================
    // 👑 A. FITUR ADMIN (Melihat & Mengelola Semua Tagihan)
    // =========================================================================

    /**
     * Admin: Melihat riwayat semua pembayaran dari seluruh penghuni
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();

            // Keamanan: pastikan yang mengakses adalah admin
            if ($user->role !== 'admin' && $user->email !== 'admin@gmail.com') {
                return response()->json(['status' => 'error', 'message' => 'Akses ditolak.'], 403);
            }

            // Mengambil semua data pembayaran bersama nama penghuni lewat join
            $payments = DB::table('payments')
                ->leftJoin('tenants', 'payments.tenant_id', '=', 'tenants.id')
                ->leftJoin('users', 'tenants.user_id', '=', 'users.id')
                ->select('payments.*', 'users.name as nama_penghuni')
                ->orderBy('payments.id', 'desc')
                ->get();

            return response()->json([
                'status' => 'success',
                'data' => $payments
            ], 200);

        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Admin: Mencatat/Membuat tagihan bulanan baru baru untuk penghuni tertentu
     */
    public function store(Request $request)
    {
        $request->validate([
            'tenant_id' => 'required|integer',
            'bulan'     => 'required|string',
            'jumlah'    => 'required|numeric',
        ]);

        $payment = Payment::create([
            'tenant_id'        => $request->tenant_id,
            'bulan'            => $request->bulan,
            'jumlah'           => $request->jumlah,
            'status'           => 'belum bayar', // default awal sebelum diupload user
            'tanggal_bayar'    => null,
            'bukti_pembayaran' => null
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Tagihan pembayaran berhasil dibuat!',
            'data'   => $payment
        ], 201);
    }

    /**
     * 🔥 DISINI PERUBAHANNYA: Mengubah nama method dari verifikasiAdmin menjadi update
     * Agar sinkron dengan pemanggilan Route::apiResource dan PUT request dari React
     */
    public function update(Request $request, $id)
    {
        try {
            $user = $request->user();

            if ($user->role !== 'admin' && $user->email !== 'admin@gmail.com') {
                return response()->json(['status' => 'error', 'message' => 'Akses ditolak.'], 403);
            }

            // Menerima status 'lunas' atau 'telat' sesuai kebutuhan aplikasi Anda
            $request->validate([
                'status' => 'required|in:lunas,telat'
            ]);

            $payment = Payment::find($id);
            if (!$payment) {
                return response()->json(['status' => 'error', 'message' => 'Data transaksi tidak ditemukan.'], 404);
            }

            // Update status menggunakan Eloquent Model
            $payment->update([
                'status'        => $request->status,
                'tanggal_bayar' => $request->status === 'lunas' ? now() : null,
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Status pembayaran berhasil diperbarui menjadi ' . $request->status
            ], 200);

        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }


    // =========================================================================
    // 🚪 B. FITUR PENGHUNI / USER (Melihat & Upload Bukti Sendiri)
    // =========================================================================

    /**
     * Penghuni: Melihat riwayat pembayaran milik dirinya sendiri
     */
    public function getTenantPayments(Request $request)
    {
        try {
            $user = $request->user();

            // Cari ID tenant berdasarkan ID User yang login
            $tenant = DB::table('tenants')->where('user_id', $user->id)->first();
            if (!$tenant) {
                return response()->json(['status' => 'success', 'data' => []], 200);
            }

            // Ambil data pembayaran milik tenant ini menggunakan Eloquent
            $payments = Payment::where('tenant_id', $tenant->id)
                ->orderBy('id', 'desc')
                ->get();

            return response()->json([
                'status' => 'success',
                'data' => $payments
            ], 200);

        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Penghuni: Mengirim form unggahan foto bukti transfer bank
     */
    public function uploadBuktiBayar(Request $request)
    {
        try {
            $user = $request->user();

            $validator = Validator::make($request->all(), [
                'bulan' => 'required|string',
                'jumlah' => 'required|numeric',
                'bukti_pembayaran' => 'required|image|mimes:jpeg,png,jpg|max:2048',
            ]);

            if ($validator->fails()) {
                return response()->json(['status' => 'error', 'message' => $validator->errors()->first()], 422);
            }

            $tenant = DB::table('tenants')->where('user_id', $user->id)->first();
            if (!$tenant) {
                return response()->json(['status' => 'error', 'message' => 'Profil penghuni tidak ditemukan.'], 404);
            }

            // Simpan gambar bukti transfer ke folder 'storage/app/public/bukti_bayar'
            $pathFile = null;
            if ($request->hasFile('bukti_pembayaran')) {
                $pathFile = $request->file('bukti_pembayaran')->store('bukti_bayar', 'public');
            }

            // Cari tahu apakah admin sudah pernah men-generate tagihan bulan tersebut
            $payment = Payment::where('tenant_id', $tenant->id)
                ->where('bulan', $request->bulan)
                ->first();

            if ($payment) {
                // Jika tagihan sudah dibuat admin sebelumnya, kita update datanya
                $payment->update([
                    'jumlah'           => $request->jumlah,
                    'bukti_pembayaran' => $pathFile,
                    'status'           => 'proses',
                ]);
            } else {
                // Jika admin belum buat tagihan, kita buat baris baru otomatis
                Payment::create([
                    'tenant_id'        => $tenant->id,
                    'bulan'            => $request->bulan,
                    'jumlah'           => $request->jumlah,
                    'bukti_pembayaran' => $pathFile,
                    'status'           => 'proses',
                    'tanggal_bayar'    => null
                ]);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Bukti pembayaran berhasil diunggah! Mohon tunggu konfirmasi admin.'
            ], 201);

        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }
}