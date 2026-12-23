<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workstations', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('floor', 80)->nullable();
            $table->string('code', 40)->nullable()->unique();
            $table->boolean('allow_lab')->default(true);
            $table->boolean('allow_emergency')->default(true);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'floor'], 'idx_workstations_active_floor');
        });

        Schema::create('specialty_workstation', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workstation_id')->constrained('workstations')->cascadeOnDelete();
            $table->foreignId('specialty_id')->constrained('specialties')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['workstation_id', 'specialty_id'], 'uq_specialty_workstation');
        });

        Schema::create('user_workstation', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('workstation_id')->constrained('workstations')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'workstation_id'], 'uq_user_workstation');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_workstation');
        Schema::dropIfExists('specialty_workstation');
        Schema::dropIfExists('workstations');
    }
};
