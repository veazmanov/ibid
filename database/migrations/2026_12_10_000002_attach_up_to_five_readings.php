<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Up to five readings attached to a thread, in the order attached (was one). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discussions', function (Blueprint $table) {
            $table->json('attached_slugs')->nullable()->after('reading_slug');
        });
        DB::table('discussions')->whereNotNull('attached_slug')->orderBy('id')->each(function ($d) {
            DB::table('discussions')->where('id', $d->id)->update(['attached_slugs' => json_encode([$d->attached_slug])]);
        });
        Schema::table('discussions', function (Blueprint $table) {
            $table->dropColumn('attached_slug');
        });
    }

    public function down(): void
    {
        Schema::table('discussions', function (Blueprint $table) {
            $table->string('attached_slug')->nullable()->after('reading_slug');
        });
        DB::table('discussions')->whereNotNull('attached_slugs')->orderBy('id')->each(function ($d) {
            DB::table('discussions')->where('id', $d->id)->update(['attached_slug' => json_decode($d->attached_slugs, true)[0] ?? null]);
        });
        Schema::table('discussions', function (Blueprint $table) {
            $table->dropColumn('attached_slugs');
        });
    }
};
