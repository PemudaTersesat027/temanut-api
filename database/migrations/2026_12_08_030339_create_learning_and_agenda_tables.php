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
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 30)->unique();
            $table->string('code', 50)->unique();
            $table->string('name', 200);
            $table->timestamps();
        });
        Schema::create('course_enrollments', function (Blueprint $table) {
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('progress_percent')->default(0);
            $table->string('next_item')->nullable();
            $table->timestamps();
            $table->primary(['course_id', 'user_id']);
            $table->index(['user_id', 'course_id']);
        });
        Schema::create('course_modules', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 30)->unique();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('title', 200);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->index(['course_id', 'position', 'id']);
        });
        Schema::create('course_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 30)->unique();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamps();
            $table->index(['course_id', 'id']);
        });
        Schema::create('course_materials', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 30)->unique();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->timestamps();
            $table->index(['course_id', 'id']);
        });
        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 30)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->string('title', 200);
            $table->text('body');
            $table->timestamps();
            $table->index(['user_id', 'created_at', 'id']);
        });
        Schema::create('agendas', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 30)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->string('title', 200);
            $table->string('type', 20);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'starts_at', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agendas');
        Schema::dropIfExists('notes');
        Schema::dropIfExists('course_materials');
        Schema::dropIfExists('course_tasks');
        Schema::dropIfExists('course_modules');
        Schema::dropIfExists('course_enrollments');
        Schema::dropIfExists('courses');
    }
};
