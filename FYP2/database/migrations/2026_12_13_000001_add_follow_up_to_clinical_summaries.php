<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_summaries', function (Blueprint $table) {
            $table->date('followUpDate')->nullable()->index();
            $table->string('followUpTicketId', 50)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('clinical_summaries', function (Blueprint $table) {
            $table->dropUnique(['followUpTicketId']);
            $table->dropIndex(['followUpDate']);
            $table->dropColumn(['followUpDate', 'followUpTicketId']);
        });
    }
};
