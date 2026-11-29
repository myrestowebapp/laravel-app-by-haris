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
        if (!Schema::hasColumn('question_and_answer', 'answer_sheet_path')) {
            Schema::table('question_and_answer', function (Blueprint $table) {
                $table->string('answer_sheet_path', 255)->nullable()->after('status_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('question_and_answer', 'answer_sheet_path')) {
            Schema::table('question_and_answer', function (Blueprint $table) {
                $table->dropColumn('answer_sheet_path');
            });
        }
    }
};
