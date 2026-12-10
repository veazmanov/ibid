<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The Wikipedia articles Ibid read for what it added from general knowledge. */
    public function up(): void
    {
        Schema::table('turns', function (Blueprint $table) {
            $table->json('sources')->nullable()->after('beyond');
        });
    }

    public function down(): void
    {
        Schema::table('turns', function (Blueprint $table) {
            $table->dropColumn('sources');
        });
    }
};
