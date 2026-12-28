<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('country', 10)->default('sa');
            $table->string('default_locale', 5)->default('ar');
            $table->string('timezone')->default('Asia/Riyadh');
            $table->string('logo_path')->nullable();
            $table->string('brand_color', 20)->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->string('plan', 20)->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offices');
    }
};
