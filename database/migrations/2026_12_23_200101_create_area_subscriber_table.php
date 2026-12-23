<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('area_subscriber', function (Blueprint $table): void {
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();

            $table->primary(['subscriber_id', 'area_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('area_subscriber');
    }
};
