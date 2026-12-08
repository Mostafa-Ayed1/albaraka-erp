<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table): void {
            $table->id();
            $table->string('booking_code', 20)->unique();
            $table->string('type')->default('clinic');
            $table->string('source')->default('website');
            $table->string('status')->default('pending');

            $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->string('patient_name');
            $table->string('patient_phone', 20);

            $table->foreignId('doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->string('address')->nullable();

            $table->date('appointment_date');
            $table->char('slot_time', 5);

            $table->unsignedInteger('subtotal_piasters');
            $table->unsignedInteger('home_visit_fee_piasters')->default(0);
            $table->unsignedInteger('total_piasters');

            $table->unsignedInteger('paid_piasters')->default(0);
            $table->string('payment_status')->default('unpaid');

            $table->timestamp('pending_expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('visited_at')->nullable();
            $table->string('unpaid_visit_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->text('notes')->nullable();

            $table->unsignedTinyInteger('active_slot_flag')
                ->storedAs("CASE WHEN status <> 'cancelled' THEN 1 ELSE NULL END")
                ->nullable();

            $table->timestamps();

            $table->unique(['doctor_id', 'appointment_date', 'slot_time', 'active_slot_flag'], 'uq_appt_active_slot');

            $table->index(['doctor_id', 'appointment_date', 'slot_time', 'status'], 'idx_appt_doctor_slot_status');
            $table->index(['status', 'appointment_date'], 'idx_appt_status_date');
            $table->index('patient_phone', 'idx_appt_patient_phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
