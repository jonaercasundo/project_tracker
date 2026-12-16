<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('hr_attendance_policies', function (Blueprint $table) {
            $table->id();
            $table->string('rule_type', 32)->unique();
            $table->boolean('enabled')->default(false);
            $table->unsignedInteger('threshold_minutes')->default(0);
            $table->unsignedInteger('threshold_occurrences')->default(1);
            $table->unsignedInteger('review_period_days')->default(1);
            $table->unsignedInteger('escalation_level')->default(1);
            $table->unsignedInteger('response_deadline_days')->default(5);
            $table->timestamps();
        });
        Schema::create('hr_approved_leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hr_employee_id')->constrained('hr_employees');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->text('reason');
            $table->foreignId('approved_by')->constrained('users', 'user_id');
            $table->timestamps();
            $table->index(['hr_employee_id', 'starts_on', 'ends_on']);
        });
        Schema::create('hr_attendance_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hr_employee_id')->constrained('hr_employees');
            $table->foreignId('hr_attendance_policy_id')->constrained('hr_attendance_policies');
            $table->date('incident_on');
            $table->string('status', 32)->default('draft');
            $table->json('supporting_records');
            $table->json('policy_snapshot');
            $table->text('nte_draft');
            $table->text('nte_final')->nullable();
            $table->timestamp('notice_approved_at')->nullable();
            $table->foreignId('notice_approved_by')->nullable()->constrained('users', 'user_id');
            $table->timestamp('notice_delivered_at')->nullable();
            $table->string('delivery_method', 100)->nullable();
            $table->text('delivery_reference')->nullable();
            $table->text('employee_response')->nullable();
            $table->timestamp('employee_responded_at')->nullable();
            $table->date('response_due_on')->nullable();
            $table->text('decision_document')->nullable();
            $table->string('decision', 32)->nullable();
            $table->text('consequence')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users', 'user_id');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['hr_employee_id', 'hr_attendance_policy_id', 'incident_on'], 'hr_case_incident_unique');
        });
        Schema::create('hr_attendance_case_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hr_attendance_case_id')->constrained('hr_attendance_cases');
            $table->foreignId('actor_id')->nullable()->constrained('users', 'user_id');
            $table->string('action', 40);
            $table->json('details')->nullable();
            $table->timestamp('created_at');
        });
        Schema::create('hr_attendance_case_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hr_attendance_case_id')->constrained('hr_attendance_cases');
            $table->foreignId('added_by')->constrained('users', 'user_id');
            $table->string('filename');
            $table->string('path');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hr_attendance_case_evidence');
        Schema::dropIfExists('hr_attendance_case_events');
        Schema::dropIfExists('hr_attendance_cases');
        Schema::dropIfExists('hr_approved_leaves');
        Schema::dropIfExists('hr_attendance_policies');
    }
};
