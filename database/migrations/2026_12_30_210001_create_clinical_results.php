<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('kind');
            $t->longText('details');
            $t->unique(['branch_id', 'kind', 'user_id']);
            $t->timestamps();
        });
        Schema::create('clinical_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('lab_task_id')->constrained();
            $t->foreignId('exam_version_id')->constrained();
            $t->unsignedInteger('revision');
            $t->unique(['lab_task_id', 'revision']);
            $t->string('status');
            $t->json('definition');
            $t->longText('payload');
            $t->json('editors');
            $t->foreignId('locked_by')->nullable()->constrained('users');
            $t->timestamp('activity')->nullable();
            $t->unsignedInteger('sequence')->default(1);
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->longText('signer')->nullable();
            $t->timestamps();
        });
        Schema::create('result_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('clinical_result_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->string('action');
            $t->longText('details');
            $t->timestamps();
        });
        Schema::create('result_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('clinical_result_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->string('mime');
            $t->longText('content');
            $t->timestamps();
        });
        Schema::create('clinical_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('lab_order_id')->constrained();
            $t->unsignedBigInteger('number');
            $t->unsignedInteger('revision');
            $t->string('token', 64)->unique();
            $t->unique(['organization_id', 'number', 'revision']);
            $t->unique(['lab_order_id', 'revision']);
            $t->json('result_ids');
            $t->json('summary');
            $t->longText('pdf');
            $t->timestamp('revoked_at')->nullable();
            $t->string('reason')->nullable();
            $t->timestamps();
        });
        Schema::create('report_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('clinical_report_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->longText('recipient');
            $t->string('channel');
            $t->timestamp('notice_required_at')->nullable();
            $t->timestamp('notified_at')->nullable();
            $t->foreignId('notified_by')->nullable()->constrained('users');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_deliveries');
        Schema::dropIfExists('clinical_reports');
        Schema::dropIfExists('result_files');
        Schema::dropIfExists('result_events');
        Schema::dropIfExists('clinical_results');
        Schema::dropIfExists('report_profiles');
    }
};
