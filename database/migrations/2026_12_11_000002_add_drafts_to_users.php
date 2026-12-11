<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Half-written questions in boxes that don't belong to a chat yet
    // (the new-chat box, a reading's box), keyed by box.
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('drafts')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('drafts');
        });
    }
};
