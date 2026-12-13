<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Addresses an admin lets in ahead of time: their sign-up skips the wait for approval.
    public function up(): void
    {
        Schema::create('preapproved_emails', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preapproved_emails');
    }
};
