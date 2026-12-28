<?php

use Database\Seeders\SyncSpecialtyOnlineFeesSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new SyncSpecialtyOnlineFeesSeeder())->run();
    }

    public function down(): void
    {
        // Non-destructive data population
    }
};
