<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('queue_transfer')) {
            return;
        }

        DB::statement('ALTER TABLE queue_transfer MODIFY ticketId VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL');
        DB::statement('ALTER TABLE queue_transfer MODIFY fromDeptId VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL');
        DB::statement('ALTER TABLE queue_transfer MODIFY toDeptId VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL');
        DB::statement('ALTER TABLE queue_transfer MODIFY doctorId VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL');
    }

    public function down(): void
    {
        // Keep the compatible string identifiers in place; ticket IDs are not numeric.
    }
};
