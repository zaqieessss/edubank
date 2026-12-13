<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Mengubah seluruh kolom nilai mata uang / finansial menjadi DECIMAL(16, 2)
     * agar mendukung presisi pecahan sen / desimal perbankan standar internasional.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            // 1. Tabel accounts
            if (Schema::hasTable('accounts')) {
                DB::statement('ALTER TABLE accounts MODIFY balance DECIMAL(16, 2) NOT NULL DEFAULT 10000.00');
            }

            // 2. Tabel transactions
            if (Schema::hasTable('transactions')) {
                DB::statement('ALTER TABLE transactions MODIFY amount DECIMAL(16, 2) NOT NULL');
                DB::statement('ALTER TABLE transactions MODIFY balance_before DECIMAL(16, 2) NOT NULL');
                DB::statement('ALTER TABLE transactions MODIFY balance_after DECIMAL(16, 2) NOT NULL');
            }

            // 3. Tabel accounting_journals
            if (Schema::hasTable('accounting_journals')) {
                DB::statement('ALTER TABLE accounting_journals MODIFY amount DECIMAL(16, 2) NOT NULL');
            }

            // 4. Tabel daily_closings
            if (Schema::hasTable('daily_closings')) {
                DB::statement('ALTER TABLE daily_closings MODIFY opening_balance DECIMAL(16, 2) NOT NULL DEFAULT 0.00');
                DB::statement('ALTER TABLE daily_closings MODIFY total_deposits DECIMAL(16, 2) NOT NULL DEFAULT 0.00');
                DB::statement('ALTER TABLE daily_closings MODIFY total_withdrawals DECIMAL(16, 2) NOT NULL DEFAULT 0.00');
                DB::statement('ALTER TABLE daily_closings MODIFY system_balance DECIMAL(16, 2) NOT NULL DEFAULT 0.00');
                DB::statement('ALTER TABLE daily_closings MODIFY physical_cash DECIMAL(16, 2) NOT NULL DEFAULT 0.00');
                DB::statement('ALTER TABLE daily_closings MODIFY difference DECIMAL(16, 2) NOT NULL DEFAULT 0.00');
            }

            // 5. Tabel pin_authorization_requests
            if (Schema::hasTable('pin_authorization_requests')) {
                DB::statement('ALTER TABLE pin_authorization_requests MODIFY amount DECIMAL(16, 2) NOT NULL');
            }

            // 6. Tabel withdrawal_requests
            if (Schema::hasTable('withdrawal_requests')) {
                DB::statement('ALTER TABLE withdrawal_requests MODIFY amount DECIMAL(16, 2) NOT NULL');
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            if (Schema::hasTable('accounts')) {
                DB::statement('ALTER TABLE accounts MODIFY balance BIGINT NOT NULL DEFAULT 10000');
            }
            if (Schema::hasTable('transactions')) {
                DB::statement('ALTER TABLE transactions MODIFY amount BIGINT NOT NULL');
                DB::statement('ALTER TABLE transactions MODIFY balance_before BIGINT NOT NULL');
                DB::statement('ALTER TABLE transactions MODIFY balance_after BIGINT NOT NULL');
            }
            if (Schema::hasTable('accounting_journals')) {
                DB::statement('ALTER TABLE accounting_journals MODIFY amount BIGINT NOT NULL');
            }
            if (Schema::hasTable('daily_closings')) {
                DB::statement('ALTER TABLE daily_closings MODIFY opening_balance BIGINT NOT NULL DEFAULT 0');
                DB::statement('ALTER TABLE daily_closings MODIFY total_deposits BIGINT NOT NULL DEFAULT 0');
                DB::statement('ALTER TABLE daily_closings MODIFY total_withdrawals BIGINT NOT NULL DEFAULT 0');
                DB::statement('ALTER TABLE daily_closings MODIFY system_balance BIGINT NOT NULL DEFAULT 0');
                DB::statement('ALTER TABLE daily_closings MODIFY physical_cash BIGINT NOT NULL DEFAULT 0');
                DB::statement('ALTER TABLE daily_closings MODIFY difference BIGINT NOT NULL DEFAULT 0');
            }
            if (Schema::hasTable('pin_authorization_requests')) {
                DB::statement('ALTER TABLE pin_authorization_requests MODIFY amount BIGINT UNSIGNED NOT NULL');
            }
        }
    }
};
