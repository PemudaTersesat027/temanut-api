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
        Schema::table('attachments', function (Blueprint $table) {
            $table->foreignId('group_id')->nullable()->constrained('groups')->restrictOnDelete();
            $table->string('group_slot', 10)->nullable();
            $table->unique(['group_id', 'group_slot']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->dropUnique(['group_id', 'group_slot']);
            $table->dropConstrainedForeignId('group_id');
            $table->dropColumn('group_slot');
        });
    }
};
