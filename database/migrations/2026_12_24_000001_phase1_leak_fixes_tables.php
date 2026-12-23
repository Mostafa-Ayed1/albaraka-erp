<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->foreignId('nurse_id')
                ->nullable()
                ->after('doctor_id')
                ->constrained('employees')
                ->nullOnDelete();
            $table->unsignedInteger('nurse_fee_piasters')
                ->default(0)
                ->after('supplies_cost_piasters');
            $table->boolean('explicit_zero_cost')
                ->default(false)
                ->after('prosthetic_cost_piasters');
            $table->string('zero_cost_reason', 255)
                ->nullable()
                ->after('explicit_zero_cost');
        });

        Schema::create('staff_earnings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->unsignedInteger('amount_piasters');
            $table->string('description', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('earned_at')->useCurrent();
            $table->timestamps();

            $table->index(['employee_id', 'earned_at'], 'idx_staff_earnings_emp_earned');
            $table->index('appointment_id', 'idx_staff_earnings_appt');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_earnings');

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('nurse_id');
            $table->dropColumn([
                'nurse_fee_piasters',
                'explicit_zero_cost',
                'zero_cost_reason',
            ]);
        });
    }
};
