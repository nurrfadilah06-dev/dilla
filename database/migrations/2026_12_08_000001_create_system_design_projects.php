<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PRD Modul Perancang Sistem (System Designer): proyek perancangan
     * pesanan klien dengan isolasi hak akses per proyek, aset desain
     * UI/UX, dan arsip source code / backup.
     */
    public function up(): void
    {
        Schema::create('system_designs', function (Blueprint $table): void {
            $table->id();
            $table->string('title'); // Judul Aplikasi (wajib).
            $table->string('client_info')->nullable(); // Informasi Klien.
            $table->json('modules')->nullable(); // Daftar modul: [{name, description}].
            $table->longText('specifications')->nullable(); // Catatan / spesifikasi tambahan.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Penugasan pengguna per proyek (Epic 1): siapa saja yang boleh
        // melihat dan mengelola perancangan ini.
        Schema::create('system_design_user', function (Blueprint $table): void {
            $table->foreignId('system_design_id')->constrained('system_designs')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['system_design_id', 'user_id']);
            $table->timestamps();
        });

        // Aset per proyek: file desain UI/UX dan source code / backup.
        // kind=design: file (.fig/.pdf/.zip/.png/.jpg) atau tautan eksternal
        // (Figma/Adobe XD). kind=backup: arsip (.zip/.rar/.tar.gz) atau
        // tautan repositori Git, beserta versi dan catatan rilis.
        Schema::create('system_design_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('system_design_id')->constrained('system_designs')->cascadeOnDelete();
            $table->enum('kind', ['design', 'backup']);
            $table->string('file_path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('external_url')->nullable();
            $table->string('version')->nullable();
            $table->text('release_notes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['system_design_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_design_files');
        Schema::dropIfExists('system_design_user');
        Schema::dropIfExists('system_designs');
    }
};
