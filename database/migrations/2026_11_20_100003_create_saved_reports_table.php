<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Laporan favorit dari report builder (Fase 19): definisi sumber, kolom, filter, dan pengelompokan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('source', 40);  // kunci di config/report-builder.php
            $table->json('definition');    // hasil ReportBuilder::normalize() tanpa tanggal tetap
            $table->timestamps();

            $table->index(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_reports');
    }
};
