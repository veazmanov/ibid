<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A reader's own transcription: private to them (the text is on disk, outside public).
        Schema::create('user_texts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('author');
            $table->string('title');
            $table->string('year', 20)->nullable();
            $table->text('reference')->nullable();
            $table->string('paginated_as', 20);
            $table->unsignedInteger('bytes');
            $table->timestamps();
        });

        // Possible transcription errors Ibid noticed, on the turn that noticed them; and those reported to the collection owner.
        Schema::table('turns', function (Blueprint $table) {
            $table->json('issues')->nullable()->after('citations');
        });
        Schema::create('transcription_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('turn_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reading_slug');
            $table->string('page')->nullable();
            $table->text('text');
            $table->text('correction')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transcription_reports');
        Schema::table('turns', fn (Blueprint $table) => $table->dropColumn('issues'));
        Schema::dropIfExists('user_texts');
    }
};
