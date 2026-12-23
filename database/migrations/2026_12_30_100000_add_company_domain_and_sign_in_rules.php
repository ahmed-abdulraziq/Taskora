<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| T-119: a company proves its email domain with a DNS TXT record; people
| with that domain then join by themselves, or ask to. T-121: a company
| can require sign-in with Google or Microsoft, and two-factor sign-in.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('domain_token', 64)->nullable()->after('domain_verified_at');
            // Set once verified: one company per domain.
            $table->string('verified_domain')->nullable()->unique()->after('domain_token');
            $table->string('join_policy', 10)->default('off')->after('verified_domain');
            $table->string('sso_provider', 20)->nullable()->after('join_policy');
            $table->boolean('two_factor_required')->default(false)->after('sso_provider');
        });

        // How the user last signed in by typing something (password, google,
        // microsoft): a "remember me" sign-in counts as that (T-121).
        Schema::table('users', function (Blueprint $table) {
            $table->string('last_sign_in_via', 20)->nullable();
        });

        Schema::create('join_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('join_requests');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('last_sign_in_via');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropUnique(['verified_domain']);
            $table->dropColumn(['domain_token', 'verified_domain', 'join_policy', 'sso_provider', 'two_factor_required']);
        });
    }
};
