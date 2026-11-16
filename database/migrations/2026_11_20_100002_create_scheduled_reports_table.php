<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan terjadwal (Fase 19): laporan + filter yang dikirim lewat email harian/mingguan/bulanan
 * dalam PDF/Excel. Dijalankan perintah laporan:kirim-terjadwal (scheduler) lewat queue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // pembuat; izin ekspornya diperiksa setiap kirim
            $table->string('name', 100);
            $table->string('report', 40);                 // kunci di config/scheduled-reports.php
            $table->json('filters')->nullable();          // kelompok, gudang, kategori
            $table->string('period', 20);                 // rentang data relatif terhadap tanggal kirim
            $table->string('frequency', 10);              // daily | weekly | monthly
            $table->unsignedTinyInteger('day_of_week')->nullable();  // 1 = Senin ... 7 = Minggu
            $table->unsignedTinyInteger('day_of_month')->nullable(); // 1–28
            $table->string('send_time', 5);               // HH:MM, Asia/Jakarta
            $table->string('format', 4);                  // xlsx | pdf
            $table->json('recipients');                   // daftar email
            $table->json('branch_ids')->nullable();       // saringan cabang pembuat saat disimpan; null = semua
            $table->boolean('is_active')->default(true);
            $table->dateTime('next_run_at')->nullable();
            $table->dateTime('last_sent_at')->nullable();
            $table->string('last_status', 10)->nullable(); // sent | failed
            $table->string('last_error', 1000)->nullable();
            $table->timestamps();

            $table->index(['is_active', 'next_run_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_reports');
    }
};
