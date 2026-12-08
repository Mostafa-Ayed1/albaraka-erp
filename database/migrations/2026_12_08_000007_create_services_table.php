<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->string('name');
            $table->text('details')->nullable();
            $table->unsignedSmallInteger('tests_count')->nullable();
            $table->unsignedInteger('orig_price_piasters')->default(0);
            $table->unsignedInteger('price_piasters');
            $table->unsignedSmallInteger('fasting_hours')->default(0);
            $table->string('sample_type')->default('دم');
            $table->string('turnaround')->default('نفس اليوم');
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
