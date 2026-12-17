<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Usage limits per plan. Taskora is free, so there is one plan ("free")
     * for now; the table exists so the numbers live in data, not code, and
     * a paid plan can be added later without changing the model.
     */
    public function up(): void
    {
        Schema::create('plan_limits', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->unsignedInteger('max_members');
            $table->unsignedInteger('max_projects');
            $table->unsignedInteger('max_departments');
            $table->unsignedInteger('max_storage_mb');
            $table->unsignedInteger('max_file_size_mb');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        DB::table('plan_limits')->insert([
            'key' => 'free',
            'name' => 'Free',
            'max_members' => 50,
            'max_projects' => 25,
            'max_departments' => 30,
            'max_storage_mb' => 1024,
            'max_file_size_mb' => 25,
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_limits');
    }
};
