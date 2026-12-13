<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A one-off .txt file of instructions or context the reader adds to a chat: one per chat, deleted with it. */
    public function up(): void
    {
        Schema::create('chat_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discussion_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->longText('text');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_files');
    }
};
