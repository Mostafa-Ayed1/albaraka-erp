<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dental_labs', function (Blueprint $table): void {
            $table->string('kind')->default('prosthetic')->after('id');
            $table->index('kind');
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->string('lab_mode', 20)->nullable()->after('dental_lab_id');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn('lab_mode');
        });

        Schema::table('dental_labs', function (Blueprint $table): void {
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });
    }
};
