<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->index(['admin_id', 'user_id', 'id'], 'chat_messages_pair_cursor_idx');
                $table->index(['admin_id', 'user_id', 'read_at'], 'chat_messages_pair_unread_idx');
            });
            return;
        }

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropForeign('chat_messages_admin_id_foreign');
            $table->dropForeign('chat_messages_user_id_foreign');
            $table->dropForeign('chat_messages_sender_id_foreign');
            $table->foreign('admin_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('sender_id')->references('id')->on('users')->restrictOnDelete();
            $table->index(['admin_id', 'user_id', 'id'], 'chat_messages_pair_cursor_idx');
            $table->index(['admin_id', 'user_id', 'read_at'], 'chat_messages_pair_unread_idx');
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropIndex('chat_messages_pair_cursor_idx');
            $table->dropIndex('chat_messages_pair_unread_idx');
            if (Schema::getConnection()->getDriverName() === 'sqlite') return;
            $table->dropForeign('chat_messages_admin_id_foreign');
            $table->dropForeign('chat_messages_user_id_foreign');
            $table->dropForeign('chat_messages_sender_id_foreign');
            $table->foreign('admin_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('sender_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
