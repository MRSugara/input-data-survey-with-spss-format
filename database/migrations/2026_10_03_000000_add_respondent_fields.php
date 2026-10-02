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
        // Kolom tambahan responden yang didefinisikan per survei (mis. komplikasi, alamat).
        Schema::create('respondent_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survey_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('name');
            $table->timestamps();
        });

        // Isi kolom tambahan, berbentuk {id kolom: nilai}.
        Schema::table('respondents', function (Blueprint $table) {
            $table->json('extra')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('respondents', function (Blueprint $table) {
            $table->dropColumn('extra');
        });

        Schema::dropIfExists('respondent_fields');
    }
};
