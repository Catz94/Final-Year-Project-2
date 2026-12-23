<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_history', function (Blueprint $table): void {
            $table->longText('plan')->nullable()->after('diagnosis');
        });
    }

    public function down(): void
    {
        Schema::table('medical_history', function (Blueprint $table): void {
            $table->dropColumn('plan');
        });
    }
};
