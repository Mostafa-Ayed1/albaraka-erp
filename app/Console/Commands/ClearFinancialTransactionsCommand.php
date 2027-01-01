<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ClearFinancialTransactionsCommand extends Command
{
    protected $signature = 'app:clear-transactions {--force : التنفيذ مباشرة بدون سؤال تأكيد}';

    protected $description = 'مسح كل الحجوزات والمصروفات والمدفوعات والرواتب وتصفير أرصدة المعامل والشركات';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('هل أنت متأكد من مسح كل الحجوزات والمصروفات والمدفوعات والرواتب؟ لا يمكن التراجع عن هذه الخطوة.')) {
            $this->warn('تم إلغاء العملية.');

            return self::FAILURE;
        }

        $tablesToClear = [
            'staff_earnings',
            'payments',
            'appointment_items',
            'dental_lab_transactions',
            'supply_company_transactions',
            'appointments',
            'expenses',
            'employee_adjustments',
            'employee_payrolls',
        ];

        $driver = DB::getDriverName();

        try {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement('SET FOREIGN_KEY_CHECKS=0');
            } elseif ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = OFF');
            }

            foreach ($tablesToClear as $table) {
                if ($driver === 'mysql' || $driver === 'mariadb') {
                    DB::table($table)->truncate();
                } else {
                    DB::table($table)->delete();
                }
            }

            DB::table('dental_labs')->update([
                'total_billed_piasters' => 0,
                'total_paid_piasters' => 0,
                'balance_piasters' => 0,
            ]);

            DB::table('supply_companies')->update([
                'total_billed_piasters' => 0,
                'total_paid_piasters' => 0,
                'balance_piasters' => 0,
            ]);
        } finally {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            } elseif ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = ON');
            }
        }

        $this->info('تم مسح كل الحجوزات والمصروفات والمعاملات المالية وتصفير أرصدة الشركات والمعامل بنجاح.');

        return self::SUCCESS;
    }
}
