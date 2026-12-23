<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visitors' "Report a problem" on a place. The reporter is kept only as a
 * keyed hash of their IP, never the IP itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('place_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 32);
            $table->string('note', 500)->nullable();
            $table->string('status', 32)->default('open');
            $table->char('reporter_hash', 64);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['place_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_reports');
    }
};
