<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Texts copied in from Stacks (stacks.vjbe.net), for its owner only.
        Schema::table('user_texts', function (Blueprint $table) {
            $table->unsignedBigInteger('stacks_id')->nullable()->after('user_id');
            $table->timestamp('synced_at')->nullable();
            $table->unique(['user_id', 'stacks_id']);
        });
    }

    public function down(): void
    {
        Schema::table('user_texts', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'stacks_id']);
            $table->dropColumn(['stacks_id', 'synced_at']);
        });
    }
};
