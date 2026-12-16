<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds indexes only; no row or column is changed.
 * On MySQL the site keeps reading and writing while an index is built: LOCK=NONE makes the server
 * refuse the change rather than lock the table. Safe to run again if it stopped half way.
 *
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
        $online = DB::getDriverName() === 'mysql';

        if ($online) {
            // Give up after 5 seconds instead of queueing (and making visitors queue) behind a long query
            DB::statement('SET SESSION lock_wait_timeout = 5');
        }

        foreach ($this->indexes as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                if (!Schema::hasTable($table) || Schema::hasIndex($table, $name)) {
                    continue;
                }

                if ($online) {
                    $list = implode('`, `', $columns);
                    DB::statement("ALTER TABLE `{$table}` ADD INDEX `{$name}` (`{$list}`), ALGORITHM=INPLACE, LOCK=NONE");
                } else {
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
