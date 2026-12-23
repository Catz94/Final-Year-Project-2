<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_summaries', function (Blueprint $table): void {
            $table->text('preliminaryImpression')->nullable();
            $table->string('doctorId', 50)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('clinical_summaries')->whereNull('doctorId')->exists()) {
            throw new RuntimeException('Cannot require a doctor on every summary while unassigned AI drafts exist. Assign a doctor first.');
        }

        Schema::table('clinical_summaries', function (Blueprint $table): void {
            $table->dropColumn('preliminaryImpression');
            $table->string('doctorId', 50)->nullable(false)->change();
        });
    }
};
