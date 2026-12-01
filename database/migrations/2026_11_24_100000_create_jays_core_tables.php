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
        // 1. Countries
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('code', 2)->unique(); // KE
            $table->string('name');
            $table->string('phone_code', 10); // +254
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        // 2. Access requests
        Schema::create('access_requests', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('phone');
            $table->string('city_neighbourhood');
            $table->string('referee_name');
            $table->string('referee_relationship');
            $table->string('referee_contact');
            $table->string('referee_church')->nullable();
            $table->text('line_about_you')->nullable();
            $table->boolean('consent_given')->default(true);
            $table->string('status')->default('new'); // new, invited, declined, archived
            $table->text('notes_from_referee_call')->nullable();
            $table->text('declined_reason')->nullable();
            $table->timestamps();
        });

        // 3. Invitations
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_request_id')->nullable()->constrained('access_requests')->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->text('personal_note')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->string('status')->default('sent'); // sent, accepted, revoked, expired
            $table->timestamp('expires_at');
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });

        // 4. Contact messages
        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->text('message');
            $table->string('status')->default('new'); // new, read, archived
            $table->timestamps();
        });

        // 5. Host applications
        Schema::create('host_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('status')->default('draft'); // draft, submitted, in_verification, awaiting_agreement, conditional, deferred, approved, rejected, archived
            $table->json('answers')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('retention_until')->nullable();
            $table->timestamps();
        });

        // 6. Application references
        Schema::create('application_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('host_applications')->cascadeOnDelete();
            $table->string('referee_name');
            $table->string('relationship')->nullable();
            $table->string('contact')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('confirmed')->default(false);
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        // 7. Application evaluations
        Schema::create('application_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->unique()->constrained('host_applications')->cascadeOnDelete();
            $table->foreignId('evaluator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('score_a')->default(0); // 0-2
            $table->unsignedTinyInteger('score_b')->default(0); // 0-5
            $table->unsignedTinyInteger('score_c')->default(0); // 0-5
            $table->unsignedTinyInteger('score_d')->default(0); // 0-5
            $table->unsignedTinyInteger('score_e')->default(0); // 0-5
            $table->unsignedTinyInteger('score_f')->default(0); // 0-3
            $table->unsignedTinyInteger('score_g')->default(0); // 0-5
            $table->unsignedTinyInteger('total_score')->default(0); // 0-30
            $table->string('suggested_outcome')->nullable(); // approve, conditional, defer, reject
            $table->text('notes')->nullable();
            $table->string('decision')->nullable(); // approved, conditional, deferred, rejected
            $table->text('decision_notes')->nullable();
            $table->text('decision_override_reason')->nullable();
            $table->text('conditions')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        // 8. Verification steps
        Schema::create('verification_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('host_applications')->cascadeOnDelete();
            $table->string('step'); // alignment_conversation, home_walkthrough, agreement_completed
            $table->boolean('completed')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        // 9. Properties
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('category')->default('home_stay'); // home_stay, farm_stay, guest_house
            $table->string('property_type')->default('Private room');
            $table->string('guest_access')->default('Private room'); // Private room, Shared room, Entire place
            $table->string('city_neighbourhood')->nullable();
            $table->text('description')->nullable();
            $table->string('bathrooms')->nullable();
            $table->json('amenities')->nullable();
            $table->json('safety_features')->nullable();
            $table->string('status')->default('pending'); // pending, active, suspended, deactivated
            $table->timestamp('last_calendar_confirmed_at')->nullable();
            $table->timestamps();
        });

        // 10. Property photos
        Schema::create('property_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->nullable()->constrained('properties')->cascadeOnDelete();
            $table->foreignId('application_id')->nullable()->constrained('host_applications')->cascadeOnDelete();
            $table->string('path');
            $table->unsignedInteger('order')->default(0);
            $table->string('caption')->nullable();
            $table->timestamps();
        });

        // 11. Property change requests
        Schema::create('property_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->json('proposed_data');
            $table->string('status')->default('pending'); // pending, approved, rejected
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        // 12. Availability dates
        Schema::create('availability_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->date('date');
            $table->string('status')->default('open'); // open, blocked_host, blocked_admin
            $table->string('reason')->nullable();
            $table->unique(['property_id', 'date']);
            $table->timestamps();
        });

        // 13. Availability changes
        Schema::create('availability_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('action'); // opened, blocked, admin_blocked
            $table->date('date_start');
            $table->date('date_end');
            $table->json('details')->nullable();
            $table->timestamps();
        });

        // 14. Calendar declarations
        Schema::create('calendar_declarations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->json('checklist_answers');
            $table->timestamp('confirmed_at');
            $table->timestamps();
        });

        // 15. Enforcement actions
        Schema::create('enforcement_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained('properties')->nullOnDelete();
            $table->string('action_type'); // block_dates, suspend, reactivate, deactivate
            $table->text('reason');
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });

        // 16. Agreements
        Schema::create('agreements', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // host_partner, statutory_legal
            $table->string('title');
            $table->string('version'); // v1.0
            $table->longText('content');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 17. Agreement acceptances
        Schema::create('agreement_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_id')->constrained('agreements')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('full_name');
            $table->string('ip_address', 45);
            $table->text('user_agent')->nullable();
            $table->timestamp('accepted_at');
            $table->timestamps();
        });

        // 18. Compliance documents
        Schema::create('compliance_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained('properties')->nullOnDelete();
            $table->string('type'); // licence, tax_records, insurance, safety
            $table->string('file_path');
            $table->string('file_name');
            $table->string('status')->default('pending_review'); // pending_review, verified, more_info_needed
            $table->date('expires_at')->nullable();
            $table->text('admin_feedback')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        // 19. Message templates
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('subject');
            $table->text('body');
            $table->timestamps();
        });

        // 20. Notification logs
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email');
            $table->string('template_code');
            $table->string('status')->default('sent');
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        // 21. Audit logs
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        // 22. Settings
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('message_templates');
        Schema::dropIfExists('compliance_documents');
        Schema::dropIfExists('agreement_acceptances');
        Schema::dropIfExists('agreements');
        Schema::dropIfExists('enforcement_actions');
        Schema::dropIfExists('calendar_declarations');
        Schema::dropIfExists('availability_changes');
        Schema::dropIfExists('availability_dates');
        Schema::dropIfExists('property_change_requests');
        Schema::dropIfExists('property_photos');
        Schema::dropIfExists('properties');
        Schema::dropIfExists('verification_steps');
        Schema::dropIfExists('application_evaluations');
        Schema::dropIfExists('application_references');
        Schema::dropIfExists('host_applications');
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('access_requests');
        Schema::dropIfExists('countries');
    }
};
