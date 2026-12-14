<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('banners') && ! Schema::hasColumn('banners', 'image_only')) {
            Schema::table('banners', function (Blueprint $table): void {
                // Image-only banners keep their own aspect ratio and get no text or buttons on top.
                $table->boolean('image_only')->default(false)->after('audience');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('banners') && Schema::hasColumn('banners', 'image_only')) {
            Schema::table('banners', function (Blueprint $table): void {
                $table->dropColumn('image_only');
            });
        }
    }
};
