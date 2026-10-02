<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Hanya menambah kolom dan tabel baru. Kolom user_id sengaja tanpa foreign key supaya
     * SQLite tidak membangun ulang tabel yang sudah berisi data.
     */
    public function up(): void
    {
        Schema::table('surveys', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->index();
        });

        // Siapa yang menginput tiap responden, untuk kerja bersama.
        Schema::table('responses', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable();
        });

        Schema::create('survey_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survey_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->timestamps();

            $table->unique(['survey_id', 'user_id']);
        });

        // Survei yang sudah ada menjadi milik akun pertama. Kalau belum ada akun,
        // akun pertama yang dibuat nanti yang mengambilnya.
        if ($owner = DB::table('users')->orderBy('id')->value('id')) {
            DB::table('surveys')->whereNull('user_id')->update(['user_id' => $owner]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('survey_members');
        Schema::table('responses', fn (Blueprint $table) => $table->dropColumn('user_id'));
        Schema::table('surveys', fn (Blueprint $table) => $table->dropColumn('user_id'));
    }
};
