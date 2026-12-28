<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offices', function (Blueprint $table) {
            // End of the paid period for manually activated (or later Paddle) plans.
            // Null while on a plan means the plan has no fixed end date.
            $table->timestamp('plan_ends_at')->nullable()->after('plan');
        });
    }

    public function down(): void
    {
        Schema::table('offices', function (Blueprint $table) {
            $table->dropColumn('plan_ends_at');
        });
    }
};
