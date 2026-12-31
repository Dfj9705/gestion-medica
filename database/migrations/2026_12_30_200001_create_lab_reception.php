<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', fn (Blueprint $t) => $t->json('reception')->nullable());
        Schema::table('exams', fn (Blueprint $t) => $t->string('sample_group')->nullable());
        Schema::create('lab_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('patient_id')->constrained();
            $t->foreignId('creator_id')->constrained('users');
            $t->unsignedBigInteger('number')->nullable();
            $t->unique(['organization_id', 'number']);
            $t->unsignedTinyInteger('priority');
            $t->string('status')->default('Borrador');
            $t->string('payment')->default('Pendiente');
            $t->json('input');
            $t->json('quote')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        Schema::create('lab_samples', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('lab_order_id')->constrained();
            $t->unsignedBigInteger('number');
            $t->unique(['organization_id', 'number']);
            $t->string('type');
            $t->string('status')->default('Pendiente');
            $t->json('history');
            $t->timestamps();
        });
        Schema::create('lab_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('lab_order_id')->constrained();
            $t->foreignId('lab_sample_id')->constrained();
            $t->foreignId('exam_version_id')->constrained();
            $t->string('name');
            $t->string('category');
            $t->unsignedTinyInteger('priority');
            $t->foreignId('assignee_id')->nullable()->constrained('users');
            $t->json('history');
            $t->string('status')->default('Pendiente');
            $t->unique(['lab_order_id', 'exam_version_id']);
            $t->timestamps();
        });
        Schema::create('lab_transfers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('lab_order_id')->constrained();
            $t->foreignId('lab_sample_id')->constrained();
            $t->foreignId('destination_id')->constrained('branches');
            $t->foreignId('sender_id')->constrained('users');
            $t->foreignId('receiver_id')->nullable()->constrained('users');
            $t->timestamp('received_at')->nullable();
            $t->timestamps();
        });
        Schema::create('lab_cancellations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('lab_order_id')->constrained();
            $t->foreignId('lab_task_id')->nullable()->constrained();
            $t->foreignId('creator_id')->constrained('users');
            $t->string('reason');
            $t->string('resolution')->nullable();
            $t->foreignId('approver_id')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->string('original_payment');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_cancellations');
        Schema::dropIfExists('lab_transfers');
        Schema::dropIfExists('lab_tasks');
        Schema::dropIfExists('lab_samples');
        Schema::dropIfExists('lab_orders');

        Schema::table('branches', fn (Blueprint $t) => $t->dropColumn('reception'));
        Schema::table('exams', fn (Blueprint $t) => $t->dropColumn('sample_group'));
    }
};
