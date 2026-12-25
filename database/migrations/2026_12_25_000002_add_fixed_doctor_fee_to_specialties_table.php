<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('specialties', function (Blueprint $table): void {
            $table->unsignedInteger('fixed_doctor_fee_piasters')
                ->nullable()
                ->after('default_commission_percent');
        });
    }

    public function down(): void
    {
        Schema::table('specialties', function (Blueprint $table): void {
            $table->dropColumn('fixed_doctor_fee_piasters');
        });
    }
};
