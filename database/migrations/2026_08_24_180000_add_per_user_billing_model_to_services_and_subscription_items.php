<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->changeSqliteBillingModels(['flat', 'per_user', 'seat_block', 'usage']);

            return;
        }

        DB::statement(
            "ALTER TABLE services
             MODIFY billing_model
             ENUM('flat','per_user','seat_block','usage')
             NOT NULL DEFAULT 'flat'"
        );

        DB::statement(
            "ALTER TABLE subscription_items
             MODIFY billing_model
             ENUM('flat','per_user','seat_block','usage')
             NOT NULL DEFAULT 'flat'"
        );
    }

    public function down(): void
    {
        if (
            DB::table('services')
                ->where('billing_model', 'per_user')
                ->exists()
            || DB::table('subscription_items')
                ->where('billing_model', 'per_user')
                ->exists()
        ) {
            throw new RuntimeException(
                'No se puede revertir mientras existan registros per_user.'
            );
        }

        if (DB::getDriverName() === 'sqlite') {
            $this->changeSqliteBillingModels(['flat', 'seat_block', 'usage']);

            return;
        }

        DB::statement(
            "ALTER TABLE services
             MODIFY billing_model
             ENUM('flat','seat_block','usage')
             NOT NULL DEFAULT 'flat'"
        );

        DB::statement(
            "ALTER TABLE subscription_items
             MODIFY billing_model
             ENUM('flat','seat_block','usage')
             NOT NULL DEFAULT 'flat'"
        );
    }

    private function changeSqliteBillingModels(array $models): void
    {
        foreach (['services', 'subscription_items'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($models): void {
                $blueprint->enum('billing_model', $models)->default('flat')->change();
            });
        }
    }
};
