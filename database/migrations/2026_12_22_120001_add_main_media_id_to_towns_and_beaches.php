<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['towns', 'beaches'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('main_media_id')->nullable()->constrained('media')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['towns', 'beaches'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('main_media_id');
            });
        }
    }
};
