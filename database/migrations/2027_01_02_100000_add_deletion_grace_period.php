<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| T-603: deleting a company or an account waits 14 days, and can be undone
| until then.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->timestamp('purge_at')->nullable()->index();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('deleted_with_account')->default(false);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deletes_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropColumn(['purge_at', 'deleted_with_account']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('deletes_at');
        });
    }
};
