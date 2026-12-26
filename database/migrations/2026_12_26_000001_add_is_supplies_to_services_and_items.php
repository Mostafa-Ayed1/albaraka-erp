<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->boolean('is_supplies')->default(false)->after('is_general');
            $table->index(['is_supplies', 'is_active'], 'idx_services_supplies_active');
        });

        Schema::table('appointment_items', function (Blueprint $table): void {
            $table->boolean('is_supplies')->default(false)->after('item_type');
        });
    }

    public function down(): void
    {
        Schema::table('appointment_items', function (Blueprint $table): void {
            $table->dropColumn('is_supplies');
        });

        Schema::table('services', function (Blueprint $table): void {
            $table->dropIndex('idx_services_supplies_active');
            $table->dropColumn('is_supplies');
        });
    }
};
