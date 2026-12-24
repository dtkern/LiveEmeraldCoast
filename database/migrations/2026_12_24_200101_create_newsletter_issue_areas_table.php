<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletter_issue_areas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('newsletter_issue_id')->constrained('newsletter_issues')->cascadeOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $table->text('note_html')->nullable();
            $table->foreignId('note_media_id')->nullable()->constrained('media')->restrictOnDelete();
            $table->foreignId('pinned_place_id')->nullable()->constrained('places')->restrictOnDelete();
            $table->json('event_ids')->nullable();
            $table->json('place_ids')->nullable();
            $table->foreignId('activity_id')->nullable()->constrained('activities')->restrictOnDelete();
            $table->foreignId('home_ad_id')->nullable()->constrained('house_ads')->nullOnDelete();
            $table->foreignId('extra_ad_id')->nullable()->constrained('house_ads')->nullOnDelete();
            $table->timestamps();

            $table->unique(['newsletter_issue_id', 'area_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_issue_areas');
    }
};
