<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('market', 20)->default('general');
            $table->string('category', 60)->nullable();
            $table->boolean('is_system')->default(false);
            $table->string('name_ar');
            $table->string('name_en')->nullable();
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->timestamps();

            $table->index(['is_system', 'market']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('templates');
    }
};
