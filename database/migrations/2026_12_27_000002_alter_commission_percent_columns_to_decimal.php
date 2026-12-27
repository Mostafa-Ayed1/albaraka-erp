<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('specialties', function (Blueprint $table): void {
            $table->decimal('default_commission_percent', 5, 2)->nullable()->change();
        });

        Schema::table('doctors', function (Blueprint $table): void {
            $table->decimal('commission_percent', 5, 2)->nullable()->change();
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->decimal('doctor_commission_percent', 5, 2)->nullable()->change();
            $table->decimal('consultation_commission_percent', 5, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('specialties', function (Blueprint $table): void {
            $table->unsignedTinyInteger('default_commission_percent')->nullable()->change();
        });

        Schema::table('doctors', function (Blueprint $table): void {
            $table->unsignedTinyInteger('commission_percent')->nullable()->change();
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->unsignedTinyInteger('doctor_commission_percent')->nullable()->change();
            $table->unsignedTinyInteger('consultation_commission_percent')->nullable()->change();
        });
    }
};
