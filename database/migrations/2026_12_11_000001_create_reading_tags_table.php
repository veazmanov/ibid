<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Each reader's own tags on readings: thematic groups, apart from the collections (which are about access). */
    public function up(): void
    {
        Schema::create('reading_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reading_slug');
            $table->string('tag', 40);
            $table->timestamps();
            $table->unique(['user_id', 'reading_slug', 'tag']);
            $table->index(['user_id', 'tag']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reading_tags');
    }
};
