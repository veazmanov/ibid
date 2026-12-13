<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The part of the reading a chat is about (null: all of it), and what it was when each question was asked.
    public function up(): void
    {
        Schema::table('discussions', fn (Blueprint $table) => $table->json('excerpt')->nullable());
        Schema::table('turns', fn (Blueprint $table) => $table->json('excerpt')->nullable());
    }

    public function down(): void
    {
        Schema::table('discussions', fn (Blueprint $table) => $table->dropColumn('excerpt'));
        Schema::table('turns', fn (Blueprint $table) => $table->dropColumn('excerpt'));
    }
};
