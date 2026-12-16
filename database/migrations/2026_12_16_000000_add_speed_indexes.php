<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds indexes only; no row or column is changed.
 * Every public fatwa page view looks up the activity log, which has had no index at all.
 */
return new class extends Migration
{
    private array $indexes = [
        'fatwa_activity_logs' => [
            'fal_question_event_index' => ['question_id', 'event'],
            'fal_user_event_index'     => ['user_id', 'event'],
            'fal_event_at_index'       => ['event', 'event_at'],
        ],
        'question_and_answer' => [
            'qa_status_published_index' => ['status', 'published_at'],
        ],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                if (Schema::hasTable($table) && !Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
                }
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as $table => $indexes) {
            foreach (array_keys($indexes) as $name) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }
};
