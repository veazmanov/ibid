<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quizzes run until the text's terms or steps run out: Ibid marks the question that covers the last one.
        Schema::table('turns', fn (Blueprint $table) => $table->boolean('last_question')->default(false));
    }

    public function down(): void
    {
        Schema::table('turns', fn (Blueprint $table) => $table->dropColumn('last_question'));
    }
};
