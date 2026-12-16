<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Fatwa Answer Sheet · #{{ $question->question_id ?: $question->id }}</title>
    <style>
        /* ── Base A4 PDF Typography (mPDF-compatible, OTL enabled) ── */
        /* Page size is set in FatwaAnswerSheetService: mPDF misreads a "size" here and spreads one fatwa over hundreds of pages. */
        @page {
            margin: 8mm 10mm 8mm 10mm;
        }

        body {
            font-family: googlesans, dejavusans, sans-serif;
            color: #0f172a;
            font-size: 9.2pt;
            line-height: 1.48;
            margin: 0;
            padding: 0;
        }

        .lang-malayalam {
            font-family: freeserif;
            line-height: 1.6;
        }

        .lang-arabic {
            font-family: xbriyaz, freeserif;
            direction: rtl;
            text-align: right;
            line-height: 1.85;
        }

        .lang-urdu {
            font-family: xbriyaz, freeserif;
            direction: rtl;
            text-align: right;
            line-height: 1.95;
        }

        /* ── Institutional Header ── */
        .header-table {
            width: 100%;
            border-bottom: 2px solid #1e4d2b;
            padding-bottom: 6px;
            margin-bottom: 8px;
            border-collapse: collapse;
        }

        .brand-title {
            font-size: 14.5pt;
            font-weight: bold;
            color: #1e4d2b;
            text-transform: uppercase;
            letter-spacing: -0.2px;
            line-height: 1.15;
        }

        .arabic-sub {
            font-family: xbriyaz, freeserif;
            font-size: 11.5pt;
            font-weight: bold;
            color: #15803d;
            direction: rtl;
            line-height: 1.3;
        }

        .sheet-badge {
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            background-color: #f0fdf4;
            color: #166534;
            border: 1px solid #bbf7d0;
            padding: 2px 6px;
            margin-top: 2px;
        }

        /* ── QR Code Card ── */
        .qr-table {
            border: 1.5px solid #cbd5e1;
            background-color: #ffffff;
            width: 92px;
            border-collapse: collapse;
        }

        /* ── Inquiry Metadata Strip ── */
        .meta-table {
            width: 100%;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            margin-bottom: 8px;
            border-collapse: collapse;
        }

        .meta-table td {
            padding: 5px 8px;
            width: 25%;
            vertical-align: top;
            border-right: 1px solid #e2e8f0;
        }

        .meta-label {
            font-size: 6.8pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.3px;
        }

        .meta-value {
            font-size: 8.6pt;
            font-weight: bold;
            color: #0f172a;
            margin-top: 1px;
        }

        /* ── Question Details Section ── */
        .section-card {
            border: 1.5px solid #cbd5e1;
            margin-bottom: 8px;
            background-color: #ffffff;
        }

        .section-title-bar {
            background-color: #f1f5f9;
            border-bottom: 1.5px solid #cbd5e1;
            padding: 5px 10px;
        }

        .section-content {
            padding: 7px 10px;
        }

        .q-label {
            font-size: 7.6pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            color: #166534;
            margin-bottom: 3px;
        }

        .short-q-box {
            background-color: #f8fafc;
            border-left: 3px solid #10b981;
            padding: 5px 8px;
            font-weight: bold;
            font-size: 10.2pt;
            color: #0f172a;
            line-height: 1.55;
            margin-bottom: 7px;
        }

        .full-q-box {
            color: #1e293b;
            font-size: 9.2pt;
            line-height: 1.6;
        }

        .full-q-box p {
            margin-top: 0;
            margin-bottom: 5px;
        }

        .loc-table {
            width: 100%;
            background-color: #fdf2f8;
            border: 1px solid #fbcfe8;
            margin-top: 7px;
            border-collapse: collapse;
        }

        .loc-table td {
            padding: 4px 8px;
            font-size: 8.2pt;
            color: #831843;
        }

        /* ── Answer Writing Space ── */
        .answer-space-card {
            border: 1.5px solid #1e4d2b;
            margin-bottom: 7px;
            background-color: #ffffff;
            page-break-inside: avoid;
        }

        .answer-space-header {
            background-color: #1e4d2b;
            color: #ffffff;
            padding: 5px 10px;
        }

        .bismillah-row {
            font-family: xbriyaz, freeserif;
            font-size: 11.5pt;
            font-weight: bold;
            text-align: center;
            padding: 4px 0;
            color: #1e4d2b;
            border-bottom: 1px dashed #cbd5e1;
            direction: rtl;
        }

        .writing-area {
            padding: 4px 10px 8px 10px;
        }

        .answer-text {
            padding: 7px 10px;
            color: #1e293b;
            font-size: 9.6pt;
            line-height: 1.65;
        }

        .answer-text p {
            margin-top: 0;
            margin-bottom: 5px;
        }

        .ref-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 5px 8px;
            margin: 5px 10px;
        }

        .ref-book {
            font-size: 8.4pt;
            color: #166534;
        }

        .ruled-line {
            border-bottom: 1px solid #e2e8f0;
            height: 22px;
        }

        /* ── Signature & Authentication Strip ── */
        .signatures-table {
            width: 100%;
            border-top: 1.5px solid #cbd5e1;
            background-color: #f8fafc;
            border-collapse: collapse;
            page-break-inside: avoid;
        }

        .signatures-table td {
            width: 50%;
            padding: 6px 10px;
            vertical-align: top;
        }

        .sig-box-table {
            width: 100%;
            border: 1px dashed #cbd5e1;
            background-color: #ffffff;
            border-collapse: collapse;
        }

        .sig-role-title {
            font-size: 7.2pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.3px;
            padding: 6px 8px 18px 8px;
        }

        .sig-line {
            border-top: 1px solid #0f172a;
            padding: 4px 8px 6px 8px;
            font-size: 7.8pt;
            font-weight: bold;
            color: #1e293b;
        }

        /* ── Footer ── */
        .footer-table {
            width: 100%;
            border-top: 1px solid #e2e8f0;
            padding-top: 4px;
            font-size: 7.4pt;
            color: #64748b;
            border-collapse: collapse;
        }
    </style>
</head>
<body>
@php
    // 1. Logo asset resolution (local filesystem path for server-side PDF rendering)
    $logoPng = public_path('assets/logo/Darul-Ifta-Logo.png');
    $logoSvg = public_path('assets/logo/logoblueNew.svg');
    $logoPath = file_exists($logoPng) ? $logoPng : (file_exists($logoSvg) ? $logoSvg : null);

    // 2. QR Code PNG Base64 Data URI targeting role-based workflow route
    $qrTargetUrl = route('fatwa.workflow.qr', $question->question_id ?: $question->id);
    $qrDataUri = \App\Services\QrCodeService::generatePngDataUri($qrTargetUrl, 4, 2);

    // 3. Language & script detection
    $fullQuestionText = (string) ($question->body ?: $question->title);
    $combinedText = ($question->title ?? '') . ' ' . $fullQuestionText;
    $isMalayalam = (bool) preg_match('/[\x{0D00}-\x{0D7F}]/u', $combinedText);
    $isArabic = (bool) preg_match('/[\x{0600}-\x{06FF}]/u', $combinedText);
    $isUrdu = $isArabic && strtolower((string) $question->language) === 'urdu';
    $langClass = $isMalayalam ? 'lang-malayalam' : ($isUrdu ? 'lang-urdu' : ($isArabic ? 'lang-arabic' : ''));

    // 4. Safe sanitization of full question preserving paragraph structure
    $hasHtml = strip_tags($fullQuestionText) !== $fullQuestionText;
    $cleanFullQuestion = $hasHtml
        ? strip_tags(\App\Services\Mail\EmailContentSanitizer::sanitizeForWeb($fullQuestionText), '<p><br><b><strong><i><em><u><ul><ol><li><blockquote>')
        : nl2br(e($fullQuestionText, false));

    // 5. Questioner Country & Place/Location extraction (Strictly NO PII)
    $user = $question->user;
    $country = $user?->country ? trim((string) $user->country) : null;
    $place = null;
    if ($user) {
        $district = trim((string) $user->district);
        $state = trim((string) $user->state);
        if ($district && $state && strtolower($district) !== strtolower($state)) {
            $place = "{$district}, {$state}";
        } elseif ($district) {
            $place = $district;
        } elseif ($state) {
            $place = $state;
        }
    }
    $locationParts = array_filter([$country, $place]);
    $locationText = !empty($locationParts) ? implode(' — ', $locationParts) : null;

    // Published fatwas carry the answer; every other status keeps the blank writing space
    $isPublishedFatwa = filled($publishedAnswer ?? null);
    $scriptClass = fn ($text) => \App\Services\FatwaAnswerSheetService::scriptClass($text, $question->language);
    $printable = fn ($text) => \App\Services\FatwaAnswerSheetService::printableText($text);
    // Some imported fatwas carry 1970 as an empty date
    $publishedOn = $question->published_at && $question->published_at->year > 1970 ? $question->published_at->format('d M Y') : 'Published';

    // 6. Adaptive writing line count so typical inquiries fill a single A4 page cleanly
    $plainLen = mb_strlen(trim(strip_tags($cleanFullQuestion)));
    $ruledLineCount = match (true) {
        $plainLen <= 250  => 14,
        $plainLen <= 600  => 11,
        $plainLen <= 1100 => 9,
        $plainLen <= 1700 => 7,
        default           => 8,
    };
@endphp

    {{-- Institutional Header + QR Code --}}
    <table class="header-table" cellspacing="0" cellpadding="0">
        <tr>
            <td width="54" valign="middle">
                @if($logoPath)
                    <img src="{{ $logoPath }}" width="48" height="48" alt="Darul Ifta Kauzariyya Logo" />
                @else
                    <div style="width: 44px; height: 44px; background-color: #1e4d2b; color: #ffffff; text-align: center; line-height: 44px; font-size: 18pt; font-weight: bold;">
                        ك
                    </div>
                @endif
            </td>
            <td valign="middle" style="padding-left: 8px;">
                <div class="brand-title">Darul Ifta Kauzariyya</div>
                <div class="arabic-sub">دار الإفتاء الكوثرية — كيرالا</div>
                <table cellspacing="0" cellpadding="0" style="margin-top: 2px;">
                    <tr>
                        <td class="sheet-badge">{{ $isPublishedFatwa ? 'Official Fatwa' : 'Official Fatwa Answer Writing Sheet' }} · ഫത്‌വ രേഖ</td>
                    </tr>
                </table>
            </td>
            <td width="98" align="right" valign="middle">
                <table class="qr-table" cellspacing="0" cellpadding="0">
                    <tr>
                        <td align="center" style="padding: 4px 4px 2px 4px;">
                            <img src="{{ $qrDataUri }}" width="68" height="68" alt="QR Code" />
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding: 0 3px 3px 3px;">
                            <div style="font-size: 6.4pt; font-weight: bold; color: #334155; letter-spacing: 0.3px;">SCAN WORKFLOW</div>
                            <div style="font-size: 5.8pt; color: #64748b;">Authorized Scholars</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Inquiry Metadata Bar (Strictly Anonymous / No Personal Information) --}}
    <table class="meta-table" cellspacing="0" cellpadding="0">
        <tr>
            <td>
                <div class="meta-label">Reference Number</div>
                <div class="meta-value">#{{ $question->question_id ?: $question->id }}</div>
            </td>
            <td>
                <div class="meta-label">Date Submitted</div>
                <div class="meta-value">{{ $question->created_at ? $question->created_at->format('d M Y') : now()->format('d M Y') }}</div>
            </td>
            <td>
                <div class="meta-label">Madhab / Category</div>
                <div class="meta-value">{{ $question->madhab?->name ?? 'Common' }} · {{ $question->category?->name ?? 'General' }}</div>
            </td>
            <td style="border-right: none;">
                <div class="meta-label">Status &amp; Mufti</div>
                <div class="meta-value" style="color: #15803d;">
                    {{ ucfirst($question->status) }} · {{ $question->assignedMufti?->name ?? 'Unassigned' }}
                </div>
            </td>
        </tr>
    </table>

    {{-- Question Details Card: Short Question, Full Question & Questioner Location --}}
    <div class="section-card">
        <div class="section-title-bar">
            <table width="100%" cellspacing="0" cellpadding="0">
                <tr>
                    <td style="font-weight: bold; font-size: 8.6pt; color: #1e293b; text-transform: uppercase;">
                        Question Details (ചോദ്യ വിവരണം)
                    </td>
                    <td align="right" style="font-size: 8pt; font-weight: bold; color: #166534;">
                        {{ $locationText ?: ($isPublishedFatwa ? '' : 'Confidential Scholar Document') }}
                    </td>
                </tr>
            </table>
        </div>

        <div class="section-content">
            {{-- 1. Short Question --}}
            <div class="q-label">Short Question / വിഷയം:</div>
            <div class="short-q-box {{ $langClass }}">
                {{ $question->title ?: '—' }}
            </div>

            {{-- 2. Full Question --}}
            <div class="q-label">Full Question (പൂർണ്ണമായ ചോദ്യം):</div>
            <div class="full-q-box {{ $langClass }}">
                {!! $cleanFullQuestion !!}
            </div>

            {{-- 3. Questioner Country & Location (Strictly Anonymous) --}}
            @if($locationText)
                <table class="loc-table" cellspacing="0" cellpadding="0">
                    <tr>
                        <td align="left">
                            <strong>Questioner Location:</strong> {{ $locationText }}
                        </td>
                        <td align="right" style="font-style: italic; color: #be185d;">
                            Anonymous · Confidential
                        </td>
                    </tr>
                </table>
            @endif
        </div>
    </div>

    {{-- Fatwa Answer (published) or Writing Space. A long answer must be free to run on to the next page. --}}
    <div class="answer-space-card" @if($isPublishedFatwa) style="page-break-inside: auto;" @endif>
        <div class="answer-space-header">
            <table width="100%" cellspacing="0" cellpadding="0">
                <tr>
                    <td style="color: #ffffff; font-weight: bold; font-size: 8.5pt; text-transform: uppercase;">
                        {{ $isPublishedFatwa ? 'Fatwa Answer (ഉത്തരം)' : 'Scholarly Ruling & Fatwa Answer Writing Space' }}
                    </td>
                    <td align="right" style="color: #bbf7d0; font-size: 7.5pt;">
                        {{ $isPublishedFatwa ? $publishedOn : 'For Mufti Official Use Only' }}
                    </td>
                </tr>
            </table>
        </div>

        <div class="bismillah-row">
            بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ · الْجَوَابُ وَبِاللَّهِ التَّوْفِيقُ
        </div>

        @if($isPublishedFatwa)
            <div class="answer-text {{ $scriptClass(strip_tags($publishedAnswer)) }}">{!! $publishedAnswer !!}</div>

            @foreach($question->references as $ref)
                <div class="ref-box">
                    @if(filled($ref->arabic_text))
                        <div class="{{ $scriptClass(preg_replace('/[A-Za-z]/', '', $ref->arabic_text)) }}">{{ $printable($ref->arabic_text) }}</div>
                    @endif
                    @if(filled($ref->book_name))
                        <div class="ref-book {{ $scriptClass(preg_replace('/[A-Za-z]/', '', $ref->book_name)) }}">{{ $printable($ref->book_name) }}</div>
                    @endif
                </div>
            @endforeach

            <div class="bismillah-row" style="border-bottom: none;">والله أعلم بالصواب</div>
        @else
        <div class="writing-area">
            @for($lineIdx = 0; $lineIdx < $ruledLineCount; $lineIdx++)
                <div class="ruled-line"></div>
            @endfor
        </div>
        @endif

        {{-- Mufti & Verifier Signature Strip --}}
        <table class="signatures-table" cellspacing="0" cellpadding="0">
            <tr>
                <td>
                    <table class="sig-box-table" cellspacing="0" cellpadding="0">
                        <tr>
                            <td class="sig-role-title">Drafted By (Assigned Mufti)</td>
                        </tr>
                        <tr>
                            <td class="sig-line">
                                Name: {{ $question->assignedMufti?->name ?? '........................' }}
                                @unless($isPublishedFatwa) &nbsp;&nbsp;&nbsp; Sign &amp; Date: ............... @endunless
                            </td>
                        </tr>
                    </table>
                </td>
                <td>
                    <table class="sig-box-table" cellspacing="0" cellpadding="0">
                        <tr>
                            <td class="sig-role-title">Verified &amp; Approved By (Ifta Board)</td>
                        </tr>
                        <tr>
                            <td class="sig-line">
                                Name: {{ $question->approver?->name ?? 'Authorized Scholar' }}
                                @unless($isPublishedFatwa) &nbsp;&nbsp;&nbsp; Sign &amp; Seal: ............... @endunless
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    {{-- Confidentiality Footer --}}
    <table class="footer-table" cellspacing="0" cellpadding="0">
        <tr>
            <td style="color: #b91c1c; font-weight: bold; text-transform: uppercase;">
                {{ $isPublishedFatwa && $question->is_public ? '' : 'Strict Internal Confidentiality · ' }}Contains No Questioner Personal Data
            </td>
            <td align="right">
                Inquiry #{{ $question->question_id ?: $question->id }} · Darul Ifta Kauzariyya Portal
            </td>
        </tr>
    </table>

</body>
</html>
