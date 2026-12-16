@extends('layouts.admin')

@section('title', 'Verification Waiting List')

@section('content')
<div class="container-fluid px-3 px-md-4 py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start mb-3 gap-3">
        <div>
            <h1 class="h4 fw-bold text-dark mb-1">വെരിഫിക്കേഷൻ വെയിറ്റിംഗ് ലിസ്റ്റ്</h1>
            <p class="text-muted small mb-0" style="max-width: 820px; line-height: 1.8;">
                പഴയ വെബ്സൈറ്റിലെ ചോദ്യം, അതിന്റെ ഉത്തരം, റഫറൻസുകൾ എന്നിവ യോജിപ്പിച്ച് പുതിയ നമ്പറിൽ ഇവിടെ വെച്ചിരിക്കുന്നു.
                ശരിയാണെങ്കിൽ ബട്ടൺ അമർത്തിയാൽ ഉടൻ പബ്ലിക് ആർക്കൈവിൽ വരും. തിരുത്താനുണ്ടെങ്കിൽ ആദ്യം Edit ഉപയോഗിക്കുക.
            </p>
        </div>
        <a href="{{ route('admin.fatwa-correction.index') }}" class="btn btn-outline-secondary btn-sm px-3 rounded-pill">
            <i class="bi bi-arrow-left me-1"></i>Data Integrity
        </a>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-4">
        <a href="{{ route('admin.fatwa-correction.waiting') }}" class="btn btn-sm rounded-pill px-3 {{ $tab === 'waiting' ? 'btn-primary' : 'btn-outline-secondary' }}">
            പരിശോധിക്കാനുള്ളവ ({{ $waitingCount }})
        </a>
        <a href="{{ route('admin.fatwa-correction.waiting', ['tab' => 'verified']) }}" class="btn btn-sm rounded-pill px-3 {{ $tab === 'verified' ? 'btn-success' : 'btn-outline-secondary' }}">
            പ്രസിദ്ധീകരിച്ചവ ({{ $verifiedCount }})
        </a>
    </div>

    @forelse($fatwas as $fatwa)
        @php
            $separation = $separations[$fatwa->question_id];
            $info = $separation->source_record_info ?? [];
            $isWaiting = $fatwa->status !== 'published';
            $refs = $fatwa->draftReferences->isNotEmpty() ? $fatwa->draftReferences : $fatwa->references;
        @endphp
        <article class="modern-card border p-3 p-md-4 mb-4" id="fatwa-{{ $fatwa->id }}">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <span class="badge bg-dark font-monospace fs-6">{{ $fatwa->question_id }}</span>
                <span class="badge bg-light text-dark border">പഴയ നമ്പർ {{ $separation->question_id }}</span>
                <span class="badge bg-light text-dark border">{{ $fatwa->madhab?->name ?? 'General' }}</span>
                <span class="text-muted small">{{ $fatwa->created_at?->format('d M Y') }}</span>
            </div>

            @if(!empty($info['doubt']))
                <div class="alert alert-danger py-2" style="line-height: 1.8;"><strong>സംശയമുണ്ട്:</strong> {{ $info['doubt'] }}</div>
            @endif
            @if(!empty($info['note']))
                <div class="alert alert-warning py-2" style="line-height: 1.8;"><strong>ശ്രദ്ധിക്കുക:</strong> {{ $info['note'] }}</div>
            @endif

            <div class="row g-4">
                <div class="col-lg-5">
                    <h2 class="h6 fw-bold text-primary">ചോദ്യം</h2>
                    <div class="fw-semibold text-dark mb-2" dir="auto" style="line-height: 1.8;">{{ $fatwa->title }}</div>
                    <div class="text-dark" dir="auto" style="line-height: 1.9; max-height: 360px; overflow-y: auto; overflow-wrap: anywhere;" tabindex="0">{!! $fatwa->safe_body !!}</div>
                </div>
                <div class="col-lg-7">
                    <h2 class="h6 fw-bold text-success">ഉത്തരം</h2>
                    <div class="text-dark" dir="auto" style="line-height: 1.9; max-height: 420px; overflow-y: auto; overflow-wrap: anywhere;" tabindex="0">{!! \App\Services\Mail\EmailContentSanitizer::sanitizeForWeb($fatwa->draft_answer ?: $fatwa->answer) !!}</div>

                    @if($refs->isNotEmpty())
                        <h2 class="h6 fw-bold text-dark mt-4">റഫറൻസുകൾ ({{ $refs->count() }})</h2>
                        @foreach($refs as $ref)
                            <div class="border rounded-3 bg-light p-3 mb-2">
                                <div dir="auto" style="line-height: 2; overflow-wrap: anywhere;">{{ $ref->arabic_text }}</div>
                                <div class="text-muted small mt-1" dir="auto">{{ $ref->book_name }}</div>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>

            @if($question = $questions[$separation->record_id] ?? null)
                <details class="border-top mt-3 pt-3">
                    <summary class="small fw-semibold text-secondary">ഈ ഉത്തരം തെറ്റായി കാണിച്ചിരുന്ന ചോദ്യം ({{ $question->question_id }}, ഇപ്പോൾ {{ $question->status }})</summary>
                    <div class="small text-dark mt-2" dir="auto" style="line-height: 1.9; overflow-wrap: anywhere;">{!! $question->safe_body !!}</div>
                    <a href="{{ route('admin.questions.show', $question) }}" class="small">ചോദ്യം തുറക്കുക</a>
                </details>
            @endif

            <div class="d-flex flex-wrap gap-2 border-top mt-3 pt-3">
                @if($isWaiting)
                    <form method="POST" action="{{ route('admin.fatwa-correction.verify', $fatwa->id) }}"
                          onsubmit="@if(!empty($info['doubt'])) if (!confirm('ഈ ചോദ്യവും ഉത്തരവും യോജിക്കുന്നതിൽ സംശയമുണ്ട്. പ്രസിദ്ധീകരിക്കട്ടെ?')) return false; @endif this.querySelector('button').disabled = true;">
                        @csrf
                        <input type="hidden" name="page" value="{{ $fatwas->currentPage() }}">
                        <button type="submit" class="btn btn-success px-4 rounded-pill fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i>ശരിയാണ്, പ്രസിദ്ധീകരിക്കുക
                        </button>
                    </form>
                    <a href="{{ route('admin.questions.answer', $fatwa) }}" class="btn btn-outline-primary px-3 rounded-pill"><i class="bi bi-pencil me-1"></i>Edit</a>
                @else
                    <a href="{{ route('fatwa.show', $fatwa->id) }}" target="_blank" rel="noopener" class="btn btn-outline-success px-3 rounded-pill"><i class="bi bi-globe me-1"></i>പബ്ലിക് പേജ് കാണുക</a>
                @endif
                <a href="{{ route('admin.questions.show', $fatwa) }}" class="btn btn-outline-secondary px-3 rounded-pill">വിശദാംശങ്ങൾ</a>
            </div>
        </article>
    @empty
        <div class="modern-card border text-center text-muted py-5">
            @if($tab === 'verified')
                ഇവിടെ നിന്ന് ഇതുവരെ ഒന്നും പ്രസിദ്ധീകരിച്ചിട്ടില്ല.
            @elseif($verifiedCount)
                എല്ലാം പരിശോധിച്ചുകഴിഞ്ഞു.
            @else
                വെയിറ്റിംഗ് ലിസ്റ്റിൽ ഒന്നുമില്ല. ഫത്‌വകൾ പുതിയ നമ്പറിലേക്ക് മാറ്റുമ്പോൾ ഇവിടെ വരും.
            @endif
        </div>
    @endforelse

    {{ $fatwas->links() }}
</div>
@endsection
