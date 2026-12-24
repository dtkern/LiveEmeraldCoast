<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletter_clicks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('newsletter_delivery_id')->constrained('newsletter_deliveries')->cascadeOnDelete();
            $table->string('link_key', 64);
            $table->string('url', 2048);
            $table->foreignId('house_ad_id')->nullable()->constrained('house_ads')->nullOnDelete();
            $table->timestamp('clicked_at');

            $table->index(['newsletter_delivery_id', 'link_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_clicks');
    }
};
