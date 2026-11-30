<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = [
        'subscribers',
        'subscriptions',
        'subscription_items',
        'services',
        'invoices',
        'payments',
        'payment_methods',
        'payment_transactions',
    ];

    public function up(): void
    {
        $this->setCurrencyDefault('DOP');
    }

    public function down(): void
    {
        $this->setCurrencyDefault('USD');
    }

    private function setCurrencyDefault(string $currency): void
    {
        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'currency')) {
                continue;
            }

            if (DB::getDriverName() === 'sqlite') {
                $length = in_array($table, ['subscription_items', 'invoices', 'payments'], true) ? 255 : 3;

                Schema::table($table, function (Blueprint $blueprint) use ($length, $currency): void {
                    $blueprint->string('currency', $length)->default($currency)->change();
                });

                continue;
            }

            DB::statement(
                "ALTER TABLE `{$table}` "
                ."ALTER COLUMN `currency` SET DEFAULT '{$currency}'"
            );
        }
    }
};
