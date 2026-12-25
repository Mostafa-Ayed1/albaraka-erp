<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->string('code', 60)->nullable()->after('id');
            $table->foreignId('specialty_id')
                ->nullable()
                ->after('type')
                ->constrained('specialties')
                ->nullOnDelete();
            $table->boolean('is_general')->default(false)->after('is_active');

            $table->index(['specialty_id', 'is_active'], 'idx_services_specialty_active');
            $table->index(['is_general', 'is_active'], 'idx_services_general_active');
            $table->index(['code'], 'idx_services_code');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->dropIndex('idx_services_specialty_active');
            $table->dropIndex('idx_services_general_active');
            $table->dropIndex('idx_services_code');
            $table->dropConstrainedForeignId('specialty_id');
            $table->dropColumn(['code', 'is_general']);
        });
    }
};
