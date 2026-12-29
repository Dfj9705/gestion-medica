<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['organizations', 'brands', 'branches'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->id();
                $t->string('name', 120);
                $t->boolean('active')->default(true);
                if ($table === 'organizations') {
                    $t->string('tax_id', 30)->unique();
                } else {
                    $parent = $table === 'brands' ? 'organization_id' : 'brand_id';
                    $t->foreignId($parent)->constrained()->restrictOnDelete();
                    $t->unique([$parent, 'name']);
                }
                if ($table === 'branches') {
                    foreach (['address', 'phone', 'header', 'hours', 'logo'] as $field) {
                        $t->string($field)->nullable();
                    }
                    $t->json('modules')->default(new Expression('(JSON_ARRAY())'));
                }
                $t->timestamps();
            });
        }
        Schema::table('users', function (Blueprint $t) {
            $t->string('username', 64)->nullable()->unique();
            $t->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $t->enum('access', ['technical', 'owner', 'staff'])->default('staff');
            $t->boolean('active')->default(true);
        });
        Schema::create('memberships', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->unique(['user_id', 'branch_id']);
            $t->timestamps();
        });
        Schema::create('private_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('module', 32);
            $t->string('name', 120);
            $t->string('path')->unique();
            $t->timestamps();
        });
        Schema::create('audit_entries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->unsignedBigInteger('branch_id')->nullable()->index();
            $t->string('event', 32);
            $t->string('subject');
            $t->unsignedBigInteger('subject_id');
            $t->timestamp('created_at')->useCurrent()->index();
        });
        Schema::create('document_sequences', function (Blueprint $t) {
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->string('kind', 32);
            $t->unsignedBigInteger('last_number')->default(0);
            $t->primary(['organization_id', 'kind']);
        });
    }

    public function down(): void
    {
        foreach (['document_sequences', 'audit_entries', 'private_documents', 'memberships'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('organization_id');
            $t->dropColumn(['username', 'access', 'active']);
        });
        foreach (['branches', 'brands', 'organizations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
