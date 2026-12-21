<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('red_tide_samples', function (Blueprint $table): void {
            $table->id();
            $table->string('hab_id', 24)->unique();
            $table->date('sampled_on');
            $table->string('location', 160);
            $table->string('county', 32);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('level', 32);
            $table->timestamps();

            $table->index('sampled_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('red_tide_samples');
    }
};
