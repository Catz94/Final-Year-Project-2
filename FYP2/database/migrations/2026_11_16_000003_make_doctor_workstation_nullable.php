<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor', function (Blueprint $table): void {
            $table->string('WorkstationId', 50)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('doctor')->whereNull('WorkstationId')->exists()) {
            throw new RuntimeException('Cannot make doctor.WorkstationId required while unassigned doctors exist. Assign their workstations first.');
        }

        Schema::table('doctor', function (Blueprint $table): void {
            $table->string('WorkstationId', 50)->nullable(false)->change();
        });
    }
};
