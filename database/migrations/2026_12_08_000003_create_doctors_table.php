<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('specialty_id')->constrained('specialties')->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('bio')->nullable();
            $table->string('photo')->nullable();
            $table->unsignedInteger('fee_piasters');
            $table->unsignedTinyInteger('commission_percent')->nullable();
            $table->boolean('is_available')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctors');
    }
};
