<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A publisher can let someone approve in their absence, until this date.
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('approver_until')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('approver_until'));
    }
};
