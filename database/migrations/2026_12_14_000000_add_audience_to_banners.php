<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('banners') && ! Schema::hasColumn('banners', 'audience')) {
            Schema::table('banners', function (Blueprint $table): void {
                // all = everyone, partner = signed-in visitors, guest = signed-out visitors.
                $table->string('audience', 16)->default('all')->after('slot')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('banners') && Schema::hasColumn('banners', 'audience')) {
            Schema::table('banners', function (Blueprint $table): void {
                $table->dropIndex(['audience']);
                $table->dropColumn('audience');
            });
        }
    }
};
