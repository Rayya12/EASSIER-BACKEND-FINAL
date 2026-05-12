<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('answer', function (Blueprint $table) {
            // Tambah question_id agar setiap jawaban terikat ke soal tertentu
            $table->foreignUuid('question_id')
                ->after('study_id')
                ->constrained('questions')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::table('answer', function (Blueprint $table) {
            $table->dropForeign(['question_id']);
            $table->dropColumn('question_id');
        });
    }
};
