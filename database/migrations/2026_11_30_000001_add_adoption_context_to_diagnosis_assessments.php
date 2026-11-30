<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diagnosis_assessments', fn (Blueprint $table) => $table->json('adoption_context')->nullable());
    }

    public function down(): void
    {
        if (DB::table('diagnosis_assessments')->whereNotNull('adoption_context')->exists()) {
            throw new RuntimeException('Hay rutas guardadas. Conserve sus datos antes de retirar la columna.');
        }
        Schema::table('diagnosis_assessments', fn (Blueprint $table) => $table->dropColumn('adoption_context'));
    }
};
