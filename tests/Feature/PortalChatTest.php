<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\PublicNotice;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalChatTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $questioner;

    protected function setUp(): void
    {
        parent::setUp();
        $adminRole = Role::firstOrCreate(['name' => 'admin'], ['guard_name' => 'web']);
        $userRole = Role::firstOrCreate(['name' => 'user'], ['guard_name' => 'web']);
        $this->admin = User::create(['role_id' => $adminRole->id, 'name' => 'Chat Admin', 'despl_name' => 'Chat Admin', 'email' => 'chat-admin@example.test', 'password' => bcrypt('password'), 'is_active' => true]);
        $this->questioner = User::create(['role_id' => $userRole->id, 'name' => 'Chat User', 'despl_name' => 'Chat User', 'email' => 'chat-user@example.test', 'mobile' => '9876543210', 'password' => bcrypt('password'), 'is_active' => true]);
    }

    public function test_guest_can_read_public_notices_but_not_private_chat(): void
    {
        PublicNotice::create(['admin_id' => $this->admin->id, 'title' => 'Public update', 'body' => 'Visible to everyone', 'is_active' => true]);
        ChatMessage::create(['admin_id' => $this->admin->id, 'user_id' => $this->questioner->id, 'sender_id' => $this->admin->id, 'body' => 'Private text']);

        $this->getJson(route('portal.notices'))->assertOk()->assertJsonPath('notices.0.title', 'Public update');
        $this->get(route('portal.chat.messages'))->assertRedirect();
    }

    public function test_admin_can_search_users_and_see_unread_count(): void
    {
        ChatMessage::create(['admin_id' => $this->admin->id, 'user_id' => $this->questioner->id, 'sender_id' => $this->questioner->id, 'body' => 'Pending reply']);

        $this->actingAs($this->admin)->getJson(route('admin.portal-chat.users', ['q' => '9876543210']))
            ->assertOk()->assertJsonPath('users.0.name', 'Chat User')->assertJsonPath('users.0.unread_count', 1);
    }

    public function test_fetching_a_conversation_does_not_mark_messages_read_until_read_endpoint_is_called(): void
    {
        $message = ChatMessage::create(['admin_id' => $this->admin->id, 'user_id' => $this->questioner->id, 'sender_id' => $this->questioner->id, 'body' => 'Unread until opened']);

        $this->actingAs($this->admin)->getJson(route('admin.portal-chat.messages', $this->questioner))->assertOk()->assertJsonPath('has_unread', true);
        $this->assertNull($message->fresh()->read_at);

        $this->actingAs($this->admin)->postJson(route('admin.portal-chat.read', $this->questioner), ['ids' => [$message->id]])->assertOk();
        $this->assertNotNull($message->fresh()->read_at);
    }

    public function test_user_poll_does_not_mark_admin_message_read_until_explicit_read(): void
    {
        $message = ChatMessage::create(['admin_id' => $this->admin->id, 'user_id' => $this->questioner->id, 'sender_id' => $this->admin->id, 'body' => 'Pending for user']);

        $this->actingAs($this->questioner)->getJson(route('portal.chat.messages'))->assertOk()->assertJsonPath('has_unread', true);
        $this->assertNull($message->fresh()->read_at);

        $this->actingAs($this->questioner)->postJson(route('portal.chat.read'), ['ids' => [$message->id]])->assertOk();
        $this->assertNotNull($message->fresh()->read_at);
    }

    public function test_admin_can_publish_edit_and_unpublish_a_public_notice(): void
    {
        $response = $this->actingAs($this->admin)->postJson(route('admin.portal-chat.notices.publish'), [
            'title' => 'Service update', 'body' => 'New announcement',
        ])->assertCreated();
        $notice = PublicNotice::findOrFail($response->json('id'));

        $this->patchJson(route('admin.portal-chat.notices.update', $notice), [
            'title' => 'Updated title', 'body' => 'Updated text',
        ])->assertOk();
        $this->getJson(route('portal.notices'))->assertJsonPath('notices.0.title', 'Updated title');
        $this->deleteJson(route('admin.portal-chat.notices.deactivate', $notice))->assertOk();
        $this->getJson(route('portal.notices'))->assertJsonCount(0, 'notices');
    }

    public function test_chat_management_is_admin_only_and_renders_real_metrics(): void
    {
        ChatMessage::create(['admin_id' => $this->admin->id, 'user_id' => $this->questioner->id, 'sender_id' => $this->admin->id, 'body' => 'Hello']);
        $this->actingAs($this->admin)->get(route('admin.chat-management'))->assertOk()->assertSee('Conversation history')->assertSee('Messages by day');
        $this->actingAs($this->questioner)->get(route('admin.chat-management'))->assertRedirect();
    }
}
