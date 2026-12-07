<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A "Find" request and its result: passages only, found by a small model, kept out of the discussion's history. */
    public function up(): void
    {
        Schema::table('turns', function (Blueprint $table) {
            $table->boolean('find')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('turns', function (Blueprint $table) {
            $table->dropColumn('find');
        });
    }
};
