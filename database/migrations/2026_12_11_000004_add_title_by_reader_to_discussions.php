<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Chats are named by a small model; a name the reader gives themselves is kept.
    public function up(): void
    {
        Schema::table('discussions', function (Blueprint $table) {
            $table->boolean('title_by_reader')->default(false);
        });
        \Illuminate\Support\Facades\DB::table('discussions')->whereNotNull('title')->update(['title_by_reader' => true]);
    }

    public function down(): void
    {
        Schema::table('discussions', function (Blueprint $table) {
            $table->dropColumn('title_by_reader');
        });
    }
};
