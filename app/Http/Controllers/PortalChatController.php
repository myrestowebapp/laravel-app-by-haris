<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Models\PublicNotice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PortalChatController extends Controller
{
    public function searchUsers(Request $request)
    {
        $term = trim((string) $request->query('q', ''));
        if (strlen($term) < 2) return response()->json(['users' => []]);

        $users = User::query()->with('role')
            ->where(function ($query) use ($term) {
                $query->where('email', 'like', '%' . $term . '%')
                    ->orWhere('mobile', 'like', '%' . $term . '%');
            })
            ->whereHas('role', fn ($query) => $query->whereIn('name', ['user', 'questioner']))
            ->limit(12)->get(['id', 'name', 'email', 'mobile', 'last_seen_at']);

        $unread = ChatMessage::query()->selectRaw('user_id, COUNT(*) AS unread_count')
            ->whereNull('read_at')->whereColumn('sender_id', 'user_id')->groupBy('user_id')
            ->pluck('unread_count', 'user_id');

        return response()->json(['users' => $users->map(fn (User $user) => [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
            'mobile' => $user->mobile, 'role' => $user->role?->name,
            'online' => $user->isOnline(2), 'last_seen_at' => $user->last_seen_at?->diffForHumans(),
            'unread_count' => (int) ($unread[$user->id] ?? 0),
        ])]);
    }

    public function adminMessages(Request $request, User $user)
    {
        abort_unless($user->hasRole('user') || $user->hasRole('questioner'), 404);
        $adminId = (int) $request->user()->id;
        $after = max(0, (int) $request->query('after', 0));
        $query = ChatMessage::where('admin_id', $adminId)->where('user_id', $user->id);
        $messages = $after
            ? (clone $query)->where('id', '>', $after)->orderBy('id')->limit(100)->get()
            : (clone $query)->latest('id')->limit(100)->get()->reverse()->values();
        $unreadCount = ChatMessage::where('admin_id', $adminId)->where('user_id', $user->id)
            ->where('sender_id', $user->id)->whereNull('read_at')->count();

        return response()->json([
            'messages' => $messages->map(fn (ChatMessage $message) => [
                'id' => $message->id, 'body' => $message->body,
                'mine' => (int) $message->sender_id === $adminId,
                'created_at' => $message->created_at->format('H:i'),
            ]),
            'has_unread' => $unreadCount > 0,
            'unread_count' => $unreadCount,
            'online' => $user->fresh()->isOnline(2),
        ]);
    }

    public function adminSend(Request $request, User $user)
    {
        abort_unless($user->hasRole('user') || $user->hasRole('questioner'), 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $message = ChatMessage::create([
            'admin_id' => $request->user()->id, 'user_id' => $user->id,
            'sender_id' => $request->user()->id, 'body' => trim($data['body']),
        ]);
        return response()->json(['id' => $message->id], 201);
    }

    public function userMessages(Request $request)
    {
        $user = $request->user();
        $adminId = ChatMessage::where('user_id', $user->id)->latest('id')->value('admin_id');
        if (!$adminId) $adminId = User::whereHas('role', fn ($query) => $query->where('name', 'admin'))->value('id');
        $after = max(0, (int) $request->query('after', 0));
        $query = $adminId ? ChatMessage::where('admin_id', $adminId)->where('user_id', $user->id) : null;
        $messages = !$query ? collect() : ($after
            ? (clone $query)->where('id', '>', $after)->orderBy('id')->limit(100)->get()
            : (clone $query)->latest('id')->limit(100)->get()->reverse()->values());
        $unreadCount = $query ? (clone $query)->where('sender_id', '!=', $user->id)->whereNull('read_at')->count() : 0;
        return response()->json(['messages' => $messages->map(fn (ChatMessage $message) => [
            'id' => $message->id, 'body' => $message->body,
            'mine' => (int) $message->sender_id === (int) $user->id,
            'created_at' => $message->created_at->format('H:i'),
        ]), 'has_unread' => $unreadCount > 0, 'unread_count' => $unreadCount]);
    }

    public function adminMarkRead(Request $request, User $user)
    {
        abort_unless($user->hasRole('user') || $user->hasRole('questioner'), 404);
        $ids = $request->validate(['ids' => ['array'], 'ids.*' => ['integer']])['ids'] ?? [];
        $query = ChatMessage::where('admin_id', $request->user()->id)->where('user_id', $user->id)
            ->where('sender_id', $user->id)->whereNull('read_at');
        if ($ids) $query->whereIn('id', $ids);
        $query->update(['read_at' => now()]);
        return response()->json(['success' => true]);
    }

    public function userMarkRead(Request $request)
    {
        $user = $request->user();
        $ids = $request->validate(['ids' => ['array'], 'ids.*' => ['integer']])['ids'] ?? [];
        $query = ChatMessage::where('user_id', $user->id)->where('sender_id', '!=', $user->id)->whereNull('read_at');
        if ($ids) $query->whereIn('id', $ids);
        $query->update(['read_at' => now()]);
        return response()->json(['success' => true]);
    }

    public function userSend(Request $request)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $user = $request->user();
        $adminId = ChatMessage::where('user_id', $user->id)->latest('id')->value('admin_id');
        if (!$adminId) $adminId = User::whereHas('role', fn ($query) => $query->where('name', 'admin'))->value('id');
        abort_unless($adminId, 503, 'Chat is not available right now.');
        $message = ChatMessage::create([
            'admin_id' => $adminId, 'user_id' => $user->id,
            'sender_id' => $user->id, 'body' => trim($data['body']),
        ]);
        return response()->json(['id' => $message->id], 201);
    }

    public function publicNotices()
    {
        $notices = PublicNotice::where('is_active', true)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->latest()->limit(5)->get(['id', 'title', 'body', 'created_at']);
        return response()->json(['notices' => $notices]);
    }

    public function publishNotice(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:4000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:now'],
        ]);
        $notice = PublicNotice::create($data + ['admin_id' => $request->user()->id, 'is_active' => true]);
        return response()->json(['id' => $notice->id], 201);
    }

    public function notices()
    {
        return response()->json(['notices' => PublicNotice::latest()->limit(30)->get()]);
    }

    public function deactivateNotice(Request $request, PublicNotice $notice)
    {
        $notice->update(['is_active' => false]);
        return response()->json(['success' => true]);
    }

    public function updateNotice(Request $request, PublicNotice $notice)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:4000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:now'],
        ]);
        $notice->update($data);
        return response()->json(['success' => true]);
    }

    public function chatManagement(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', 'in:user,questioner'],
            'status' => ['nullable', 'in:online,offline'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'user' => ['nullable', 'integer'],
        ]);
        $query = ChatMessage::query()->selectRaw('admin_id, user_id, MAX(id) AS last_id, MAX(created_at) AS last_at, COUNT(*) AS message_count, SUM(CASE WHEN read_at IS NULL AND sender_id = user_id THEN 1 ELSE 0 END) AS unread_count')
            ->groupBy('admin_id', 'user_id')->orderByDesc('last_id');
        if ($term = trim((string) ($filters['q'] ?? ''))) {
            $ids = User::where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")->orWhere('mobile', 'like', "%{$term}%"))->pluck('id');
            $query->whereIn('user_id', $ids);
        }
        if ($role = $filters['role'] ?? null) $query->whereIn('user_id', User::whereHas('role', fn ($q) => $q->where('name', $role))->select('id'));
        if (($filters['status'] ?? null) === 'online') $query->whereIn('user_id', User::where('last_seen_at', '>=', now()->subMinutes(2))->select('id'));
        if (($filters['status'] ?? null) === 'offline') $query->whereIn('user_id', User::where(fn ($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subMinutes(2)))->select('id'));
        if (!empty($filters['from'])) $query->havingRaw('MAX(created_at) >= ?', [\Carbon\Carbon::parse($filters['from'])->startOfDay()]);
        if (!empty($filters['to'])) $query->havingRaw('MAX(created_at) <= ?', [\Carbon\Carbon::parse($filters['to'])->endOfDay()]);
        $conversations = $query->paginate(20)->withQueryString();
        $conversationRows = $conversations->getCollection();
        $participants = User::with('role')->whereIn('id', $conversationRows->pluck('user_id'))->get()->keyBy('id');
        $lastMessages = ChatMessage::whereIn('id', $conversationRows->pluck('last_id'))->get()->keyBy('id');
        $conversationRows->transform(function ($row) use ($participants, $lastMessages) {
            $row->participant = $participants->get($row->user_id);
            $row->last_message = $lastMessages->get($row->last_id);
            return $row;
        });
        $totalMessages = ChatMessage::count();
        $totalConversations = DB::query()->fromSub(ChatMessage::select('admin_id', 'user_id')->groupBy('admin_id', 'user_id'), 'conversations')->count();
        $metrics = [
            'messages' => $totalMessages,
            'conversations' => $totalConversations,
            'users' => ChatMessage::distinct('user_id')->count('user_id'),
            'online' => User::whereHas('role', fn ($q) => $q->whereIn('name', ['user', 'questioner']))->where('last_seen_at', '>=', now()->subMinutes(2))->count(),
            'offline' => User::whereHas('role', fn ($q) => $q->whereIn('name', ['user', 'questioner']))->where(fn ($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subMinutes(2)))->count(),
            'unread' => ChatMessage::whereNull('read_at')->whereColumn('sender_id', 'user_id')->count(),
            'active' => ChatMessage::where('created_at', '>=', now()->subDay())->distinct('user_id')->count('user_id'),
            'notices' => PublicNotice::where('is_active', true)->count(),
        ];
        $daily = ChatMessage::query()->selectRaw('DATE(created_at) AS day, COUNT(*) AS total')->where('created_at', '>=', now()->subDays(6)->startOfDay())->groupBy('day')->orderBy('day')->get();
        $roleActivity = DB::table('chat_messages as messages')->join('users', 'users.id', '=', 'messages.sender_id')->join('roles', 'roles.id', '=', 'users.role_id')->select('roles.name')->selectRaw('COUNT(*) AS total')->groupBy('roles.name')->orderByDesc('total')->get();
        $selectedUser = null;
        $history = null;
        if ($request->filled('user')) {
            $selectedUser = User::find($request->integer('user'));
            if ($selectedUser && ($selectedUser->hasRole('user') || $selectedUser->hasRole('questioner'))) {
                $history = ChatMessage::where('admin_id', $request->user()->id)->where('user_id', $selectedUser->id)->latest('id')->paginate(50, ['*'], 'history_page')->withQueryString();
            } else {
                $selectedUser = null;
            }
        }
        return view('admin.chat-management.index', compact('conversations', 'metrics', 'daily', 'roleActivity', 'selectedUser', 'history'));
    }
}
