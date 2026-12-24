<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletter_issues', function (Blueprint $table): void {
            $table->id();
            $table->date('sends_on')->unique();
            $table->string('status', 32);
            $table->string('subject_override', 150)->nullable();
            $table->text('note_html')->nullable();
            $table->foreignId('note_media_id')->nullable()->constrained('media')->restrictOnDelete();
            $table->timestamp('built_at')->nullable();
            $table->timestamp('send_started_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->boolean('sent_without_preview')->default(false);
            $table->string('skip_reason', 255)->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_issues');
    }
};
