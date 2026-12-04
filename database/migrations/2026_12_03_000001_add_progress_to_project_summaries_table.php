<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('project_summaries', function (Blueprint $table) {
            $table->timestamp('progress_at')->nullable();
            $table->unsignedBigInteger('progress_bytes')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('project_summaries', function (Blueprint $table) {
            $table->dropColumn(['progress_at', 'progress_bytes']);
        });
    }
};