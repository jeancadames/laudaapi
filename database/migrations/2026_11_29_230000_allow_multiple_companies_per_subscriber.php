<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (Schema::getIndexes('companies') as $index) {
            if ($index['unique'] && $index['columns'] === ['subscriber_id']) {
                if (! Schema::hasIndex('companies', 'companies_subscriber_id_index')) {
                    Schema::table('companies', fn (Blueprint $table) => $table->index('subscriber_id'));
                }
                Schema::table('companies', fn (Blueprint $table) => $table->dropUnique($index['name']));
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasIndex('companies', ['subscriber_id'], 'unique')) {
            // The database rejects rollback if sister companies exist. Their ownership is preserved.
            Schema::table('companies', fn (Blueprint $table) => $table->unique('subscriber_id'));
        }
    }
};
