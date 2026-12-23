<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_password_reset_tokens', function (Blueprint $table): void {
            $table->string('email', 100);
            $table->string('role', 20);
            $table->char('tokenHash', 64);
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['email', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_password_reset_tokens');
    }
};
