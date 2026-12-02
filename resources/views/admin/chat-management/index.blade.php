@extends('layouts.admin')

@section('title', 'Chat Management')

@section('content')
<div class="container-fluid px-3 px-lg-4 py-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div><h1 class="h3 fw-bold mb-1">Chat Management</h1><p class="text-muted mb-0">Messages, activity, and public notices</p></div>
        <button class="btn btn-primary rounded-pill" type="button" onclick="document.getElementById('pac-launch')?.click()"><i class="bi bi-chat-dots me-1"></i>Open chat & notices</button>
    </div>

    <div class="row g-3 mb-4">
        @foreach([['Messages',$metrics['messages'],'bi-chat-left-text'],['Conversations',$metrics['conversations'],'bi-people'],['Messaging users',$metrics['users'],'bi-person'],['Online',$metrics['online'],'bi-circle-fill'],['Offline',$metrics['offline'],'bi-circle'],['Unread',$metrics['unread'],'bi-envelope-exclamation'],['Active today',$metrics['active'],'bi-activity'],['Active notices',$metrics['notices'],'bi-megaphone']] as [$label,$value,$icon])
            <div class="col-6 col-md-4 col-xl-3"><div class="card h-100 border-0 shadow-sm"><div class="card-body d-flex justify-content-between align-items-center"><div><div class="small text-muted">{{ $label }}</div><div class="fs-4 fw-bold">{{ number_format($value) }}</div></div><i class="bi {{ $icon }} fs-3 text-success"></i></div></div></div>
        @endforeach
    </div>

    <div class="card border-0 shadow-sm mb-4"><div class="card-body">
        <h2 class="h5 fw-bold">Messages by day</h2><div class="d-flex align-items-end gap-2" style="height:150px">
            @php($maxDaily = max(1, (int) $daily->max('total')))
            @foreach($daily as $day)<div class="flex-fill text-center"><div class="bg-success rounded-top mx-auto" style="height:{{ max(4, (int) ($day->total / $maxDaily * 115)) }}px;max-width:42px" title="{{ $day->total }} messages"></div><small class="text-muted">{{ \Carbon\Carbon::parse($day->day)->format('D') }}</small></div>@endforeach
        </div>
    </div></div>

    <div class="card border-0 shadow-sm mb-4"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><h2 class="h5 fw-bold mb-0">Conversation history</h2><span class="small text-muted">{{ $conversations->total() }} conversations</span></div>
        <form method="GET" class="row g-2 mb-3">
            <div class="col-12 col-md-4"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Search name, email, or phone"></div>
            <div class="col-6 col-md-2"><select class="form-select" name="role"><option value="">All roles</option><option value="user" @selected(request('role')==='user')>User</option><option value="questioner" @selected(request('role')==='questioner')>Questioner</option></select></div>
            <div class="col-6 col-md-2"><select class="form-select" name="status"><option value="">Any status</option><option value="online" @selected(request('status')==='online')>Online</option><option value="offline" @selected(request('status')==='offline')>Offline</option></select></div>
            <div class="col-6 col-md-1"><input class="form-control" type="date" name="from" value="{{ request('from') }}" aria-label="From date"></div>
            <div class="col-6 col-md-1"><input class="form-control" type="date" name="to" value="{{ request('to') }}" aria-label="To date"></div>
            <div class="col-12 col-md-2"><button class="btn btn-outline-primary w-100">Filter</button></div>
        </form>
        <div class="table-responsive"><table class="table align-middle"><thead><tr><th>User</th><th>Presence</th><th>Last message</th><th>Messages</th><th>Unread</th><th></th></tr></thead><tbody>
        @forelse($conversations as $conversation)
            <tr><td><strong>{{ $conversation->participant?->name ?? 'Deleted user' }}</strong><div class="small text-muted">{{ $conversation->participant?->email }} · {{ $conversation->participant?->mobile }}</div><small class="text-muted">{{ $conversation->participant?->role?->name }}</small></td>
            <td>@if($conversation->participant?->isOnline(2))<span class="badge text-bg-success">Online</span>@else<span class="badge text-bg-secondary">Offline</span><div class="small text-muted">{{ $conversation->participant?->last_seen_at?->diffForHumans() ?? 'Never seen' }}</div>@endif</td>
            <td class="text-truncate" style="max-width:260px">{{ $conversation->last_message?->body }}<div class="small text-muted">{{ $conversation->last_message?->created_at?->format('d M Y, H:i') }}</div></td>
            <td>{{ number_format($conversation->message_count) }}</td><td>@if($conversation->unread_count)<span class="badge text-bg-danger">{{ $conversation->unread_count }}</span>@else—@endif</td>
            <td><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.chat-management', array_merge(request()->except('page'), ['user'=>$conversation->user_id])) }}">History</a></td></tr>
        @empty<tr><td colspan="6" class="text-center text-muted py-4">No conversations match this search.</td></tr>@endforelse
        </tbody></table></div>{{ $conversations->links() }}
    </div></div>

    <div class="card border-0 shadow-sm mb-4"><div class="card-body"><h2 class="h5 fw-bold">Role-wise messaging</h2><div class="d-flex flex-wrap gap-2">@forelse($roleActivity as $activity)<span class="badge rounded-pill text-bg-light border text-dark px-3 py-2">{{ ucfirst($activity->name) }}: {{ number_format($activity->total) }}</span>@empty<span class="text-muted small">No messages yet.</span>@endforelse</div></div></div>

    @if($selectedUser && $history)
    <div class="card border-0 shadow-sm"><div class="card-body"><h2 class="h5 fw-bold">History with {{ $selectedUser->name }}</h2>
        <div class="list-group list-group-flush">@foreach($history as $message)<div class="list-group-item px-0"><div class="d-flex justify-content-between gap-2"><strong>{{ (int)$message->sender_id === (int)$message->admin_id ? 'Admin' : $selectedUser->name }}</strong><small class="text-muted">{{ $message->created_at->format('d M Y, H:i') }} · {{ $message->read_at ? 'Read' : 'Unread' }}</small></div><div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $message->body }}</div></div>@endforeach</div>{{ $history->links() }}
    </div></div>
    @endif
</div>
@endsection
