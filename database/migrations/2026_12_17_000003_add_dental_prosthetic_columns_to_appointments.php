<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->foreignId('dental_lab_id')->nullable()->after('doctor_id')->constrained('dental_labs')->nullOnDelete();
            $table->string('prosthetic_description')->nullable()->after('dental_lab_id');
            $table->unsignedInteger('prosthetic_cost_piasters')->default(0)->after('total_piasters');
            $table->unsignedTinyInteger('doctor_commission_percent')->nullable()->after('prosthetic_cost_piasters');
            $table->unsignedInteger('doctor_share_piasters')->default(0)->after('doctor_commission_percent');
            $table->unsignedInteger('center_share_piasters')->default(0)->after('doctor_share_piasters');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('dental_lab_id');
            $table->dropColumn([
                'prosthetic_description',
                'prosthetic_cost_piasters',
                'doctor_commission_percent',
                'doctor_share_piasters',
                'center_share_piasters',
            ]);
        });
    }
};
