<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('message')->nullable();
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('locale', 5)->default('ar');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['office_id', 'status']);
            $table->index(['office_id', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('requests');
    }
};
