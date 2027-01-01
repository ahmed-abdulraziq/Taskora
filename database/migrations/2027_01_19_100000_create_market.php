<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The freelancer marketplace: who offers their work, what companies need
 * done, and everything from the first offer to the last review.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('freelancer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('slug', 60)->unique();
            $table->string('headline', 120);
            $table->string('specialty', 20)->index();
            // Text, not JSON: searched as words.
            $table->text('skills');
            $table->text('bio');
            $table->string('city', 100)->nullable();
            $table->json('works');
            $table->boolean('published')->default(false);
            $table->boolean('available')->default(true);
            // By the platform, after a report.
            $table->timestamp('hidden_at')->nullable();
            // A freelance certificate or a commercial register: its number
            // only, never a picture of it.
            $table->string('verify_kind', 20)->nullable();
            $table->text('verify_number')->nullable();
            $table->string('verify_status', 12)->nullable()->index();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('market_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('description');
            $table->string('specialty', 20);
            $table->text('skills');
            $table->decimal('budget_min', 14, 2);
            $table->decimal('budget_max', 14, 2);
            $table->string('currency', 3);
            $table->unsignedSmallInteger('days');
            // The last day for offers.
            $table->date('closes_on');
            $table->string('status', 12);
            $table->timestamp('hidden_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'closes_on']);
        });

        Schema::create('market_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->unsignedSmallInteger('days');
            $table->text('message');
            $table->string('status', 12);
            $table->timestamps();

            $table->unique(['market_project_id', 'user_id']);
        });

        Schema::create('market_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('side', 12);
            $table->text('body')->nullable();
            $this->file($table);
            $table->timestamps();
        });

        Schema::create('market_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_offer_id')->constrained()->cascadeOnDelete();
            // The freelancer.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Where the work happens: null is a new project, made when the
            // work starts.
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3);
            $table->text('deliverables');
            $table->date('due_on');
            $table->string('status', 12);
            // Goes up with each change, so nobody agrees to terms they
            // haven't seen.
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_side', 12)->nullable();
            $table->string('cancel_reason', 1000)->nullable();
            // The money moves outside Taskora: each side says so here.
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('expense_id')->nullable()->constrained('erp_expenses')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('market_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_agreement_id')->constrained()->cascadeOnDelete();
            $table->text('note');
            $this->file($table);
            // accepted or changes, and what to change.
            $table->string('response', 12)->nullable();
            $table->text('response_note')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('market_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_agreement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('freelancer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            // Who wrote it.
            $table->string('side', 12);
            $table->unsignedTinyInteger('rating');
            $table->text('body')->nullable();
            // Once both are in, or the time to write one is over.
            $table->timestamp('shown_at');
            $table->timestamps();

            $table->unique(['market_agreement_id', 'side']);
            $table->index(['freelancer_id', 'side', 'shown_at']);
            $table->index(['company_id', 'side', 'shown_at']);
        });

        // For the platform's admins, not any company's.
        Schema::create('market_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject_type', 12);
            $table->unsignedBigInteger('subject_id');
            $table->string('reason', 20);
            $table->text('body')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 1000)->nullable();
            $table->timestamps();

            $table->index(['handled_at', 'id']);
        });

        // A Guest whose agreement gave them their place in a project works
        // on its tasks; other Guests only read them.
        Schema::table('project_user', function (Blueprint $table) {
            $table->foreignId('agreement_id')->nullable()->constrained('market_agreements')->nullOnDelete();
        });

        // Came in through the marketplace: takes no seat, and leaves with
        // the last agreement.
        Schema::table('company_user', function (Blueprint $table) {
            $table->boolean('via_market')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('company_user', fn (Blueprint $table) => $table->dropColumn('via_market'));
        Schema::table('project_user', fn (Blueprint $table) => $table->dropConstrainedForeignId('agreement_id'));

        foreach (['reports', 'reviews', 'deliveries', 'agreements', 'messages', 'offers', 'projects'] as $name) {
            Schema::dropIfExists('market_'.$name);
        }

        Schema::dropIfExists('freelancer_profiles');
    }

    private function file(Blueprint $table): void
    {
        $table->string('file_disk', 40)->nullable();
        $table->string('file_path')->nullable();
        $table->string('file_name', 200)->nullable();
        $table->string('file_mime', 120)->nullable();
        $table->unsignedBigInteger('file_size')->nullable();
    }
};
