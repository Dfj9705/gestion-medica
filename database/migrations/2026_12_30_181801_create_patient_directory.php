<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->string('number', 32);
            $t->unique(['organization_id', 'number']);
            $t->string('name', 120);
            $t->string('surname', 120);
            $t->string('sex', 32);
            $t->date('birth_date')->nullable();
            $t->unsignedInteger('age_value')->nullable();
            $t->string('age_unit', 10)->nullable();
            $t->date('declared_on')->nullable();
            foreach (['document_type', 'document', 'email', 'phone', 'address', 'justification'] as $k) {
                $t->string($k)->nullable();
            }
            $t->unique(['organization_id', 'document_type', 'document']);
            $t->index(['organization_id', 'surname', 'name', 'birth_date']);
            $t->foreignId('merged_into')->nullable()->constrained('patients')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('patient_merges', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            foreach (['source_id', 'target_id'] as $k) {
                $t->foreignId($k)->constrained('patients')->restrictOnDelete();
            }
            $t->foreignId('requested_by')->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->string('reason');
            $t->foreignId('branch_id')->constrained();
            $t->timestamps();
        });
        Schema::create('clinics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->string('name', 120);
            $t->boolean('active')->default(true);
            foreach (['phone', 'email', 'address', 'notes'] as $k) {
                $t->string($k)->nullable();
            }
            $t->index(['organization_id', 'name']);
            foreach (['town', 'department', 'contact'] as $k) {
                $t->string($k)->nullable();
            }
            $t->timestamps();
        });
        Schema::create('physicians', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->string('name', 120);
            $t->boolean('active')->default(true);
            foreach (['phone', 'email', 'address', 'notes'] as $k) {
                $t->string($k)->nullable();
            }
            $t->index(['organization_id', 'name']);
            $t->string('license', 60)->nullable();
            $t->unique(['organization_id', 'license']);
            $t->string('specialty')->nullable();
            $t->string('justification')->nullable();
            $t->timestamps();
        });
        Schema::create('clinic_physician', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->foreignId('clinic_id')->constrained();
            $t->foreignId('physician_id')->constrained();
            $t->unique(['clinic_id', 'physician_id']);
            $t->timestamps();
        });
        Schema::create('branch_physician', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('physician_id')->constrained();
            $t->unique(['branch_id', 'physician_id']);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_physician');
        Schema::dropIfExists('clinic_physician');
        Schema::dropIfExists('physicians');
        Schema::dropIfExists('clinics');
        Schema::dropIfExists('patient_merges');
        Schema::dropIfExists('patients');
    }
};
