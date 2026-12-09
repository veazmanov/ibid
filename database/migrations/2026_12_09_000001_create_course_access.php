<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who may use which collection, set by the admin on /access. Starts from
 * the old BAS_COURSE_READERS list in .env.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_modes', function (Blueprint $table) {
            $table->string('course')->primary();
            $table->string('mode'); // everyone, listed, hidden
            $table->timestamps();
        });

        Schema::create('course_readers', function (Blueprint $table) {
            $table->id();
            $table->string('course');
            $table->string('email');
            $table->timestamps();
            $table->unique(['course', 'email']);
        });

        foreach (config('bas.course_readers', []) as $course => $emails) {
            foreach ($emails as $email) {
                DB::table('course_readers')->insertOrIgnore([
                    'course' => $course, 'email' => strtolower($email), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('course_readers');
        Schema::dropIfExists('course_modes');
    }
};
