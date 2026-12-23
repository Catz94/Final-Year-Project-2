<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private array $departments = [
        'General',
        'Internal Medicine',
        'General Surgery',
        'Orthopaedics',
        'Paediatrics',
        'Obstetrics & Gynaecology',
        'ENT',
        'Ophthalmology',
        'Dermatology',
        'Emergency',
    ];

    public function up(): void
    {
        foreach ($this->departments as $name) {
            if (DB::table('department')->where('deptName', $name)->exists()) {
                continue;
            }

            $base = Str::upper(Str::slug($name));
            $base = Str::substr($base !== '' ? $base : 'DEPARTMENT', 0, 45);
            $deptId = 'DEPT-' . $base;
            $suffix = 2;

            while (DB::table('department')->where('deptId', $deptId)->exists()) {
                $suffixText = '-' . $suffix++;
                $deptId = 'DEPT-' . Str::substr($base, 0, 45 - Str::length($suffixText)) . $suffixText;
            }

            DB::table('department')->insert([
                'deptId' => $deptId,
                'deptName' => $name,
            ]);
        }
    }

    public function down(): void
    {
        // Keep department records on rollback because they may already be referenced
        // by doctors or queue tickets.
    }
};
