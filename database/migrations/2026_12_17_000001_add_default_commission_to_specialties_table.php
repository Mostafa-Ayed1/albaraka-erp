<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('specialties', function (Blueprint $table): void {
            $table->unsignedTinyInteger('default_commission_percent')->nullable()->after('fee_range_label');
        });
    }

    public function down(): void
    {
        Schema::table('specialties', function (Blueprint $table): void {
            $table->dropColumn('default_commission_percent');
        });
    }
};
