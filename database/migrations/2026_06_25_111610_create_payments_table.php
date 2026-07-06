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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            
            //  TAMBAHAN 1: Kolom untuk menyimpan nama bulan tagihan
            $table->string('bulan'); 
            
            $table->decimal('jumlah', 10, 2);
            $table->date('tanggal_bayar')->nullable();
            
            // Disamakan menjadi 'bukti_pembayaran' agar match dengan controller & frontend kita
            $table->string('bukti_pembayaran')->nullable(); 
            
            //  TAMBAHAN 2: Menyelipkan opsi 'proses' di dalam enum status
            $table->enum('status', ['belum bayar', 'proses', 'lunas', 'telat'])->default('belum bayar');
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
