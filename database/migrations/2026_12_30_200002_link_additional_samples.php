<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lab_samples', fn (Blueprint $table) => $table->foreignId('additional_task_id')->nullable()->constrained('lab_tasks'));
    }

    public function down(): void
    {
        Schema::table('lab_samples', fn (Blueprint $table) => $table->dropConstrainedForeignId('additional_task_id'));
    }
};
