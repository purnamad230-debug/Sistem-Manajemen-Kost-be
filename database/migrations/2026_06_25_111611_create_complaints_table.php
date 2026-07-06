<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            
            // Relasi ke tabel users (Menandai siapa penghuni yang mengadu)
            // Menggunakan foreignId agar penulisan lebih singkat, modern, dan rapi
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            
            // Informasi Keluhan
            $table->string('judul_keluhan');
            $table->string('kategori'); // Contoh: Fasilitas Kamar, Air, Listrik, dll.
            $table->text('deskripsi_keluhan')->nullable();
            
            // Bukti Foto Kerusakan (Sangat berguna untuk fitur komplain kost)
            $table->string('foto_keluhan')->nullable(); 
            
            // Status Keluhan (Satu tabel digunakan bersama oleh Admin & User)
            // Default 'pending' saat penghuni baru mengirim laporan
            $table->enum('status', ['pending', 'proses', 'selesai'])->default('pending');
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('complaints');
    }
};