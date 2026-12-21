<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->unsignedInteger('queue_number')->nullable()->after('slot_time');
        });

        // Backfill sequential queue numbers per (appointment_date, specialty_id or type)
        $rows = DB::table('appointments')
            ->leftJoin('doctors', 'doctors.id', '=', 'appointments.doctor_id')
            ->where('appointments.status', '!=', 'cancelled')
            ->orderBy('appointments.appointment_date')
            ->orderBy('appointments.id')
            ->get([
                'appointments.id',
                'appointments.appointment_date',
                'appointments.type',
                'doctors.specialty_id',
            ]);

        $counters = [];
        foreach ($rows as $row) {
            $scope = $row->specialty_id !== null ? 'spec_' . $row->specialty_id : 'type_' . $row->type;
            $key = $row->appointment_date . '|' . $scope;
            $counters[$key] = ($counters[$key] ?? 0) + 1;

            DB::table('appointments')
                ->where('id', $row->id)
                ->update(['queue_number' => $counters[$key]]);
        }
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn('queue_number');
        });
    }
};
