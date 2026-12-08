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
        Schema::create('discussions', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 30)->unique();
            $table->foreignId('post_id')->unique()->constrained('posts')->cascadeOnDelete();
            $table->string('title', 200);
            $table->foreignId('best_answer_id')->nullable()->constrained('comments')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('comments', function (Blueprint $table) {
            $table->foreignId('discussion_id')->nullable()->constrained('discussions')->cascadeOnDelete();
            $table->index(['discussion_id', 'created_at', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->dropIndex(['discussion_id', 'created_at', 'id']);
            $table->dropConstrainedForeignId('discussion_id');
        });
        Schema::dropIfExists('discussions');
    }
};
