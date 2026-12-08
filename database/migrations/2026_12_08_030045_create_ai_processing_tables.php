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
        Schema::create('ai_processings', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 30)->unique();
            $table->foreignId('post_id')->unique()->constrained('posts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('comment_id')->nullable()->unique()->constrained('comments')->nullOnDelete();
            $table->string('status', 20);
            $table->string('failure_reason', 40)->nullable();
            $table->boolean('counts_toward_quota')->default(false);
            $table->unsignedSmallInteger('attempt')->default(0);
            $table->string('provider', 40)->nullable();
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->decimal('estimated_cost', 14, 8)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
        Schema::create('ai_quota_windows', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedInteger('used')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_quota_windows');
        Schema::dropIfExists('ai_processings');
    }
};
