<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Semua perubahan bersifat menambah (tabel/kolom baru yang boleh kosong), supaya data
     * yang sudah terinput tidak ikut ditulis ulang. Karena itu scale_id sengaja tanpa
     * foreign key: di SQLite menambah foreign key berarti membangun ulang tabel questions.
     */
    public function up(): void
    {
        // Skala: kelompok soal yang skornya dijumlahkan, dengan kategori menurut batas bawah.
        Schema::create('scales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survey_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('name');
            $table->string('variable')->nullable();
            $table->json('categories')->nullable();
            $table->timestamps();
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->string('type')->default('choice');
            $table->string('variable')->nullable();
            $table->unsignedBigInteger('scale_id')->nullable();
        });

        Schema::table('options', function (Blueprint $table) {
            $table->decimal('score', 8, 2)->nullable();
        });

        // Isi jawaban untuk soal isian angka dan teks.
        Schema::table('answers', function (Blueprint $table) {
            $table->text('value')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('answers', fn (Blueprint $table) => $table->dropColumn('value'));
        Schema::table('options', fn (Blueprint $table) => $table->dropColumn('score'));
        Schema::table('questions', fn (Blueprint $table) => $table->dropColumn(['type', 'variable', 'scale_id']));
        Schema::dropIfExists('scales');
    }
};
