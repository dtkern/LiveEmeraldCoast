<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscribers', function (Blueprint $table): void {
            $table->timestamp('suppressed_at')->nullable()->after('unsubscribed_at');
            $table->string('suppressed_reason', 32)->nullable()->after('suppressed_at');
            $table->unsignedSmallInteger('soft_bounce_count')->default(0)->after('suppressed_reason');
        });
    }

    public function down(): void
    {
        Schema::table('subscribers', function (Blueprint $table): void {
            $table->dropColumn(['suppressed_at', 'suppressed_reason', 'soft_bounce_count']);
        });
    }
};
