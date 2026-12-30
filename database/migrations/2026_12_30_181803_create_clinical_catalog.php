<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->string('name', 150);
            $t->boolean('active')->default(false);
            $t->unique(['organization_id', 'name']);
            $t->string('source_key', 64)->nullable();
            $t->unique(['organization_id', 'source_key']);
            $t->string('prefix', 12);
            $t->unique(['organization_id', 'prefix']);
            $t->timestamps();
        });
        Schema::create('specimen_types', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->string('name', 150);
            $t->boolean('active')->default(false);
            $t->unique(['organization_id', 'name']);
            $t->timestamps();
        });
        Schema::create('measure_units', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->string('name', 150);
            $t->boolean('active')->default(false);
            $t->unique(['organization_id', 'name']);
            $t->timestamps();
        });
        Schema::create('exams', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->string('name', 150);
            $t->boolean('active')->default(false);
            $t->unique(['organization_id', 'name']);
            $t->string('source_key', 64)->nullable();
            $t->unique(['organization_id', 'source_key']);
            $t->string('code', 40);
            $t->unique(['organization_id', 'code']);
            $t->foreignId('exam_category_id')->constrained();
            $t->string('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('exam_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->foreignId('exam_id')->constrained();
            $t->unsignedInteger('revision');
            $t->unique(['exam_id', 'revision']);
            $t->json('definition');
            $t->decimal('price', 12, 2);
            $t->date('starts_on');
            $t->foreignId('author_id')->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->index(['exam_id', 'starts_on']);
            $t->timestamps();
        });
        Schema::create('exam_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->string('name', 150);
            $t->boolean('active')->default(false);
            $t->unique(['organization_id', 'name']);
            $t->string('code', 40);
            $t->unique(['organization_id', 'code']);
            $t->json('components');
            $t->decimal('price', 12, 2)->nullable();
            $t->timestamps();
        });
        Schema::create('branch_rates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('exam_id')->constrained();
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->boolean('enabled');
            $t->decimal('special_price', 12, 2)->nullable();
            $t->unique(['branch_id', 'exam_id', 'starts_on']);
            $t->timestamps();
        });
        Schema::create('rate_windows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->foreignId('branch_id')->constrained();
            $t->unsignedTinyInteger('weekday')->nullable();
            $t->date('holiday')->nullable();
            $t->time('start_time');
            $t->time('end_time');
            $t->boolean('active')->default(true);
            $t->index(['branch_id', 'weekday', 'holiday']);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_windows');
        Schema::dropIfExists('branch_rates');
        Schema::dropIfExists('exam_profiles');
        Schema::dropIfExists('exam_versions');
        Schema::dropIfExists('exams');
        Schema::dropIfExists('measure_units');
        Schema::dropIfExists('specimen_types');
        Schema::dropIfExists('exam_categories');
    }
};
