<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    // 1. FUNGSI REGISTRASI (Dipakai dari halaman depan oleh Calon Penghuni)
    public function register(Request $request)
    {
        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:6',
            // Hapus request role dari client agar aman, kita kunci otomatis di bawah
        ]);

        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
            'role'     => 'penghuni', // 🔥 DISESUAIKAN: Mengikuti mind map kelompok Anda ('penghuni')
        ]);

        // Buat token akses otomatis setelah register
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'success'      => true,
            'message' => 'Registrasi berhasil, akun penghuni siap digunakan!',
            'access_token' => $token,
            'token_type'   => 'Bearer',
            'user'         => $user
        ], 201);
    }

    // 2. FUNGSI LOGIN (Tetap seperti milik Anda, hanya disesuaikan komentar penjelasnya)
    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        // Cek apakah email ada di database
        $user = User::where('email', $request->email)->first();

        // Cek password cocok atau tidak
        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Email atau password salah.'
            ], 401);
        }

        // Buat token login baru via Sanctum
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role // Nilainya 'admin' atau 'penghuni' sesuai tabel DB
            ]
        ], 200);
    }

    // 3. FUNGSI LOGOUT
    public function logout(Request $request)
    {
        // Hapus token yang sedang digunakan untuk login saat ini
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Berhasil logout, token dihapus.'
        ]);
    }
}
