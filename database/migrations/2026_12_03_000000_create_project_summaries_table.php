<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('project_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('summary')->nullable();
            $table->json('sources')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->string('stage')->default('idle');
            $table->string('error')->nullable();
            $table->uuid('generation_id')->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamp('stage_started_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_summaries');
    }
};