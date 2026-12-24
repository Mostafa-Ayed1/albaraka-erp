<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->foreignId('employee_id')
                ->nullable()
                ->after('appointment_id')
                ->constrained('employees')
                ->nullOnDelete();
            $table->foreignId('employee_adjustment_id')
                ->nullable()
                ->after('employee_id')
                ->constrained('employee_adjustments')
                ->nullOnDelete();

            $table->index('employee_id', 'idx_expenses_employee');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropIndex('idx_expenses_employee');
            $table->dropConstrainedForeignId('employee_adjustment_id');
            $table->dropConstrainedForeignId('employee_id');
        });
    }
};
