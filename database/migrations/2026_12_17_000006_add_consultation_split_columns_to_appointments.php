<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->unsignedInteger('consultation_fee_piasters')->default(0)->after('total_piasters');
            $table->unsignedTinyInteger('consultation_commission_percent')->nullable()->after('consultation_fee_piasters');
            $table->unsignedInteger('consultation_doctor_share_piasters')->default(0)->after('consultation_commission_percent');
            $table->unsignedInteger('consultation_center_share_piasters')->default(0)->after('consultation_doctor_share_piasters');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn([
                'consultation_fee_piasters',
                'consultation_commission_percent',
                'consultation_doctor_share_piasters',
                'consultation_center_share_piasters',
            ]);
        });
    }
};
