<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_payroll_id')->constrained('employee_payrolls')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->char('month', 7);
            $table->string('kind');
            $table->unsignedInteger('amount_piasters');
            $table->string('reason');
            $table->date('occurred_on');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['employee_payroll_id', 'kind']);
            $table->index(['employee_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_adjustments');
    }
};
