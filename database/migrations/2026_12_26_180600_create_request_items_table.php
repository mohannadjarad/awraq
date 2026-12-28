<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('requests')->cascadeOnDelete();
            $table->foreignId('source_template_item_id')->nullable()->constrained('template_items')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type', 20)->default('file');
            $table->boolean('required')->default(true);
            $table->json('options')->nullable();
            $table->json('accepted_types')->nullable();
            $table->unsignedSmallInteger('max_files')->default(10);
            $table->unsignedInteger('sort_order')->default(0);
            $table->text('response_value')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['request_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_items');
    }
};
