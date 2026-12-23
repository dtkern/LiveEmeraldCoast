<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('house_ads', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('headline', 60);
            $table->string('body', 140);
            $table->string('button_label', 24);
            $table->string('url', 500);
            $table->foreignId('media_id')->constrained('media')->restrictOnDelete();
            $table->json('slots');
            $table->json('area_ids')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('house_ads');
    }
};
