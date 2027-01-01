<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supply_companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('phone', 20)->nullable();
            $table->string('contact_person')->nullable();
            $table->unsignedBigInteger('total_billed_piasters')->default(0);
            $table->unsignedBigInteger('total_paid_piasters')->default(0);
            $table->bigInteger('balance_piasters')->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('supply_company_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supply_company_id')->constrained('supply_companies')->restrictOnDelete();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->string('kind'); // charge | payment | reversal
            $table->unsignedBigInteger('amount_piasters');
            $table->string('description');
            $table->string('payment_method')->nullable();
            $table->string('reference')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamps();

            $table->index(['supply_company_id', 'kind'], 'idx_supply_tx_company_kind');
            $table->index('expense_id', 'idx_supply_tx_expense');
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->foreignId('supply_company_id')
                ->nullable()
                ->after('employee_adjustment_id')
                ->constrained('supply_companies')
                ->nullOnDelete();
            $table->foreignId('supply_company_transaction_id')
                ->nullable()
                ->after('supply_company_id')
                ->constrained('supply_company_transactions')
                ->nullOnDelete();

            $table->index('supply_company_id', 'idx_expenses_supply_company');
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $perms = [
            'supply_companies.view',
            'supply_companies.manage',
            'supply_companies.pay',
        ];

        foreach ($perms as $perm) {
            Permission::query()->firstOrCreate([
                'name' => $perm,
                'guard_name' => 'web',
            ]);
        }

        if ($owner = Role::query()->where('name', 'owner')->where('guard_name', 'web')->first()) {
            $owner->givePermissionTo($perms);
        }

        if ($reception = Role::query()->where('name', 'reception')->where('guard_name', 'web')->first()) {
            $reception->givePermissionTo(['supply_companies.pay']);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropIndex('idx_expenses_supply_company');
            $table->dropConstrainedForeignId('supply_company_transaction_id');
            $table->dropConstrainedForeignId('supply_company_id');
        });

        Schema::dropIfExists('supply_company_transactions');
        Schema::dropIfExists('supply_companies');
    }
};
