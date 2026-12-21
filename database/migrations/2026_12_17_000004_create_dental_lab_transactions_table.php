<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dental_lab_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dental_lab_id')->constrained('dental_labs')->restrictOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->string('kind'); // charge | payment | reversal
            $table->unsignedInteger('amount_piasters');
            $table->string('description');
            $table->string('payment_method')->nullable();
            $table->string('reference')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamps();

            $table->index(['dental_lab_id', 'kind']);
            $table->index('appointment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dental_lab_transactions');
    }
};
