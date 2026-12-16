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
        if (! Schema::hasTable('hr_attendance_policies')) {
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
        }
        if (! Schema::hasTable('hr_approved_leaves')) {
            Schema::create('hr_approved_leaves', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hr_employee_id')->constrained('hr_employees');
                $table->date('starts_on');
                $table->date('ends_on');
                $table->text('reason');
                $table->unsignedBigInteger('approved_by')->index();
                $table->timestamps();
                $table->index(['hr_employee_id', 'starts_on', 'ends_on']);
            });
        }
        if (! Schema::hasTable('hr_attendance_cases')) {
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
                $table->unsignedBigInteger('notice_approved_by')->nullable()->index();
                $table->timestamp('notice_delivered_at')->nullable();
                $table->string('delivery_method', 100)->nullable();
                $table->text('delivery_reference')->nullable();
                $table->text('employee_response')->nullable();
                $table->timestamp('employee_responded_at')->nullable();
                $table->date('response_due_on')->nullable();
                $table->text('decision_document')->nullable();
                $table->string('decision', 32)->nullable();
                $table->text('consequence')->nullable();
                $table->unsignedBigInteger('decided_by')->nullable()->index();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();
                $table->unique(['hr_employee_id', 'hr_attendance_policy_id', 'incident_on'], 'hr_case_incident_unique');
            });
        }
        if (! Schema::hasTable('hr_attendance_case_events')) {
            Schema::create('hr_attendance_case_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hr_attendance_case_id')->constrained('hr_attendance_cases');
                $table->unsignedBigInteger('actor_id')->nullable()->index();
                $table->string('action', 40);
                $table->json('details')->nullable();
                $table->timestamp('created_at');
            });
        }
        if (! Schema::hasTable('hr_attendance_case_evidence')) {
            Schema::create('hr_attendance_case_evidence', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hr_attendance_case_id')->constrained('hr_attendance_cases');
                $table->unsignedBigInteger('added_by')->index();
                $table->string('filename');
                $table->string('path');
                $table->timestamps();
            });
        }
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
