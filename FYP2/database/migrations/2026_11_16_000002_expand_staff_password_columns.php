<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin', function (Blueprint $table): void {
            $table->string('adminPassword', 255)->change();
        });

        Schema::table('doctor', function (Blueprint $table): void {
            $table->string('doctorPassword', 255)->change();
        });
    }

    public function down(): void
    {
        $hasLongAdminPasswords = DB::table('admin')->whereRaw('CHAR_LENGTH(adminPassword) > 50')->exists();
        $hasLongDoctorPasswords = DB::table('doctor')->whereRaw('CHAR_LENGTH(doctorPassword) > 50')->exists();

        if ($hasLongAdminPasswords || $hasLongDoctorPasswords) {
            throw new \RuntimeException('Cannot shrink staff password columns while password hashes longer than 50 characters exist.');
        }

        Schema::table('admin', function (Blueprint $table): void {
            $table->string('adminPassword', 50)->change();
        });

        Schema::table('doctor', function (Blueprint $table): void {
            $table->string('doctorPassword', 50)->change();
        });
    }
};
