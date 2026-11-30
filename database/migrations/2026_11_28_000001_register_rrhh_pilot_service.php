<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('services')->where('service_key', 'rrhh')->exists()) {
            return;
        }

        DB::table('services')->insert([
            'title' => 'LAUDA RRHH',
            'short_description' => 'Gestión de personal y nómina.',
            'slug' => 'rrhh',
            'service_key' => 'rrhh',
            'launch_mode' => 'external',
            'integration_mode' => 'sso',
            'external_url' => 'https://rrhh.laudaapi.com',
            'launch_path' => '/business/identity',
            'category' => 'people_operations',
            'is_standalone' => true,
            'billable' => false,
            'active' => false,
            'config' => json_encode(['rrhh_catalog_seed' => true], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('services')->where('service_key', 'rrhh')->where('config->rrhh_catalog_seed', true)
            ->update(['active' => false, 'updated_at' => now()]);
    }
};
