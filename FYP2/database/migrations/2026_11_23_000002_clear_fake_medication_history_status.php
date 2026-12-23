<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('medical_history')
            ->where('medicationHistory', '已完成临床复查')
            ->update(['medicationHistory' => '']);
    }

    public function down(): void
    {
        // This cleanup removes a hard-coded status that was never medication data.
    }
};
