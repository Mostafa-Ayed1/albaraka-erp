<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->index(['appointment_date', 'status'], 'idx_appt_date_status');
            $table->index(['status', 'pending_expires_at'], 'idx_appt_status_expires');
            $table->index(['patient_phone', 'status'], 'idx_appt_phone_status');
            $table->index(['appointment_date', 'queue_number'], 'idx_appt_date_queue');
            $table->index('payment_status', 'idx_appt_payment_status');
        });

        Schema::table('appointment_items', function (Blueprint $table): void {
            $table->index(['appointment_id', 'item_type'], 'idx_appt_items_appt_type');
        });

        Schema::table('specialties', function (Blueprint $table): void {
            $table->index(['is_active', 'sort_order'], 'idx_spec_active_sort');
        });

        Schema::table('doctors', function (Blueprint $table): void {
            $table->index(['specialty_id', 'is_available'], 'idx_doc_spec_available');
        });

        Schema::table('news_posts', function (Blueprint $table): void {
            $table->index(['is_published', 'published_at'], 'idx_news_pub_date');
        });

        Schema::table('dental_lab_transactions', function (Blueprint $table): void {
            $table->index(['occurred_at', 'kind'], 'idx_dlt_occurred_kind');
        });

        Schema::table('employee_payrolls', function (Blueprint $table): void {
            $table->index(['status', 'paid_at'], 'idx_payroll_status_paid');
        });

        Schema::table('employee_adjustments', function (Blueprint $table): void {
            $table->index(['occurred_on', 'kind'], 'idx_adj_occurred_kind');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropIndex('idx_appt_date_status');
            $table->dropIndex('idx_appt_status_expires');
            $table->dropIndex('idx_appt_phone_status');
            $table->dropIndex('idx_appt_date_queue');
            $table->dropIndex('idx_appt_payment_status');
        });

        Schema::table('appointment_items', function (Blueprint $table): void {
            $table->dropIndex('idx_appt_items_appt_type');
        });

        Schema::table('specialties', function (Blueprint $table): void {
            $table->dropIndex('idx_spec_active_sort');
        });

        Schema::table('doctors', function (Blueprint $table): void {
            $table->dropIndex('idx_doc_spec_available');
        });

        Schema::table('news_posts', function (Blueprint $table): void {
            $table->dropIndex('idx_news_pub_date');
        });

        Schema::table('dental_lab_transactions', function (Blueprint $table): void {
            $table->dropIndex('idx_dlt_occurred_kind');
        });

        Schema::table('employee_payrolls', function (Blueprint $table): void {
            $table->dropIndex('idx_payroll_status_paid');
        });

        Schema::table('employee_adjustments', function (Blueprint $table): void {
            $table->dropIndex('idx_adj_occurred_kind');
        });
    }
};
