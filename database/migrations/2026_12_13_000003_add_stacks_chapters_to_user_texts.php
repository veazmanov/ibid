<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_texts', function (Blueprint $table) {
            // Chapters from Stacks, [number, title, page label]: the text's pickable sections.
            $table->json('stacks_chapters')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_texts', fn (Blueprint $table) => $table->dropColumn('stacks_chapters'));
    }
};
