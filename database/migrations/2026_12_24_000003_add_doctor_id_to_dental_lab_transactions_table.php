<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dental_lab_transactions', function (Blueprint $table): void {
            $table->foreignId('doctor_id')
                ->nullable()
                ->after('appointment_id')
                ->constrained('doctors')
                ->nullOnDelete();

            $table->index('doctor_id', 'idx_dlt_doctor');
        });
    }

    public function down(): void
    {
        Schema::table('dental_lab_transactions', function (Blueprint $table): void {
            $table->dropIndex('idx_dlt_doctor');
            $table->dropConstrainedForeignId('doctor_id');
        });
    }
};
