<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fatwa Answer Sheet · #{{ $question->question_id }}</title>
    
    {{-- Google Fonts for high-fidelity Malayalam, Arabic, Urdu and English scripts --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Amiri:ital,wght@0,400;0,700;1,400&family=Noto+Naskh+Arabic:wght@400;600;700&family=Noto+Nastaliq+Urdu:wght@400;700&family=Noto+Sans:wght@400;500;600;700&family=Noto+Serif+Malayalam:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        /* ── CSS Reset & Base Rules ── */
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', 'Noto Sans', sans-serif;
            background-color: #f1f5f9;
            color: #0f172a;
            line-height: 1.5;
            font-size: 13px;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* ── Typography & Language Classes ── */
        .lang-malayalam {
            font-family: 'Noto Serif Malayalam', 'Noto Sans', serif !important;
            line-height: 1.85 !important;
        }

        .lang-arabic {
            font-family: 'Noto Naskh Arabic', 'Amiri', serif !important;
            direction: rtl;
            text-align: right;
            line-height: 2.0 !important;
        }

        .lang-urdu {
            font-family: 'Noto Nastaliq Urdu', 'Noto Naskh Arabic', serif !important;
            direction: rtl;
            text-align: right;
            line-height: 2.2 !important;
        }

        /* ── Floating Toolbar (Hidden when printing) ── */
        .pdf-toolbar {
            position: fixed;
            top: 15px;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(15, 23, 42, 0.94);
            backdrop-filter: blur(10px);
            padding: 8px 20px;
            border-radius: 50px;
            display: flex;
            align-items: center;
            gap: 12px;
            color: #fff;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
            z-index: 9999;
            font-size: 13px;
        }

        .pdf-toolbar button, .pdf-toolbar a {
            background: rgba(255, 255, 255, 0.15);
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.25);
            padding: 5px 14px;
            border-radius: 20px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-weight: 600;
            font-size: 12px;
            transition: all 0.2s;
        }

        .pdf-toolbar button:hover, .pdf-toolbar a:hover {
            background: #fff;
            color: #0f172a;
        }

        .pdf-toolbar .btn-print-main {
            background: #10b981 !important;
            border-color: #10b981 !important;
            color: #fff !important;
        }
        .pdf-toolbar .btn-print-main:hover {
            background: #059669 !important;
        }

        /* ── Paper Simulation & Single A4 Page Print Layout ── */
        .sheet-container {
            width: 210mm;
            min-height: 297mm;
            margin: 70px auto 30px auto;
            background: #ffffff;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            border-radius: 4px;
            padding: 10mm 14mm 10mm 14mm;
            display: flex;
            flex-direction: column;
            position: relative;
            box-sizing: border-box;
        }

        /* ── Institutional Header ── */
        .inst-header {
            border-bottom: 2px solid #1e4d2b;
            padding-bottom: 8px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .inst-brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .inst-logo {
            width: 52px;
            height: 52px;
            object-fit: contain;
        }

        .inst-title h1 {
            font-size: 18px;
            font-weight: 800;
            color: #1e4d2b;
            letter-spacing: -0.2px;
            text-transform: uppercase;
            margin-bottom: 1px;
            line-height: 1.2;
        }

        .inst-title .arabic-sub {
            font-family: 'Amiri', 'Noto Naskh Arabic', serif;
            font-size: 14px;
            color: #15803d;
            font-weight: 700;
            direction: rtl;
            line-height: 1.2;
        }

        .inst-title .sheet-badge {
            display: inline-block;
            font-size: 9.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            background: #f0fdf4;
            color: #166534;
            border: 1px solid #bbf7d0;
            padding: 1px 7px;
            border-radius: 4px;
            margin-top: 2px;
        }

        /* ── Prominent QR Code in Header ── */
        .header-qr-box {
            text-align: center;
            background: #ffffff;
            padding: 5px 6px;
            border: 1.5px solid #e2e8f0;
            border-radius: 8px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.04);
            flex-shrink: 0;
        }

        .header-qr-box img {
            width: 76px;
            height: 76px;
            display: block;
            margin: 0 auto;
        }

        .header-qr-box .qr-label {
            font-size: 8px;
            font-weight: 700;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-top: 2px;
        }

        .header-qr-box .qr-sub {
            font-size: 7px;
            color: #94a3b8;
        }

        /* ── Inquiry Meta Grid ── */
        .meta-strip {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 8px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 7px 12px;
            margin-bottom: 10px;
        }

        .meta-item {
            display: flex;
            flex-direction: column;
        }

        .meta-label {
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.4px;
            margin-bottom: 1px;
        }

        .meta-value {
            font-size: 11.5px;
            font-weight: 700;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* ── Question Details Card (Short Q, Full Q & Questioner Location) ── */
        .section-card {
            border: 1.5px solid #e2e8f0;
            border-radius: 6px;
            margin-bottom: 10px;
            background: #fff;
            overflow: hidden;
            page-break-inside: avoid;
        }

        .section-title-bar {
            background: #f1f5f9;
            border-bottom: 1.5px solid #e2e8f0;
            padding: 5px 12px;
            font-weight: 700;
            font-size: 11.5px;
            color: #1e293b;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .section-content {
            padding: 8px 12px;
        }

        /* Question Sub-blocks */
        .q-sub-block {
            margin-bottom: 6px;
        }

        .q-sub-block:last-child {
            margin-bottom: 0;
        }

        .q-label {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #166534;
            display: flex;
            align-items: center;
            gap: 4px;
            margin-bottom: 2px;
        }

        .short-q-box {
            background: #f8fafc;
            border-left: 3px solid #10b981;
            padding: 4px 8px;
            font-weight: 700;
            font-size: 12.5px;
            color: #0f172a;
            line-height: 1.6;
            border-radius: 0 4px 4px 0;
        }

        .full-q-box {
            color: #1e293b;
            font-size: 12px;
            line-height: 1.7;
            word-break: break-word;
            padding: 4px 0 2px 0;
        }

        .full-q-box p {
            margin-bottom: 4px;
        }

        .full-q-box p:last-child {
            margin-bottom: 0;
        }

        .location-strip {
            display: flex;
            align-items: center;
            gap: 6px;
            background: #fdf2f8;
            border: 1px solid #fbcfe8;
            border-radius: 4px;
            padding: 3px 8px;
            font-size: 11px;
            color: #831843;
            margin-top: 4px;
        }

        .location-strip .loc-badge {
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 3px;
        }

        .location-strip .loc-val {
            font-weight: 600;
            color: #9d174d;
        }

        .location-strip .anon-note {
            margin-left: auto;
            font-size: 9.5px;
            color: #be185d;
            font-style: italic;
        }

        /* ── Answer Writing Space (Flexibly Expands on A4 Sheet) ── */
        .answer-space-card {
            border: 1.5px solid #1e4d2b;
            border-radius: 6px;
            margin-bottom: 8px;
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            background: #ffffff;
            page-break-inside: avoid;
        }

        .answer-space-header {
            background: #1e4d2b;
            color: #ffffff;
            padding: 6px 12px;
            font-weight: 700;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .bismillah-row {
            font-family: 'Amiri', 'Noto Naskh Arabic', serif;
            font-size: 13.5px;
            font-weight: 700;
            text-align: center;
            padding: 5px 0;
            color: #1e4d2b;
            border-bottom: 1px dashed #cbd5e1;
            direction: rtl;
        }

        /* Ruled lines for clean handwriting (Dynamically fills remaining A4 space) */
        .ruled-writing-lines {
            flex: 1 1 auto;
            min-height: 140px;
            background-image: repeating-linear-gradient(
                transparent,
                transparent 25px,
                #e2e8f0 25px,
                #e2e8f0 26px
            );
            background-position: 0 6px;
            padding: 6px 12px;
            position: relative;
        }

        .writing-watermark {
            position: absolute;
            top: 45%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-family: 'Amiri', serif;
            font-size: 48px;
            color: rgba(30, 77, 43, 0.04);
            pointer-events: none;
            direction: rtl;
            user-select: none;
        }

        /* ── Signature & Authentication Section ── */
        .signatures-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
            padding: 8px 12px;
            border-top: 1.5px solid #cbd5e1;
            margin-top: auto;
            background: #f8fafc;
            page-break-inside: avoid;
        }

        .sig-box {
            border: 1px dashed #cbd5e1;
            border-radius: 4px;
            padding: 6px 10px;
            background: #ffffff;
        }

        .sig-role-title {
            font-size: 9.5px;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.4px;
            margin-bottom: 18px;
        }

        .sig-line {
            border-top: 1px solid #0f172a;
            padding-top: 3px;
            display: flex;
            justify-content: space-between;
            font-size: 10px;
            font-weight: 600;
            color: #1e293b;
        }

        /* ── Footer ── */
        .sheet-footer {
            margin-top: auto;
            padding-top: 6px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 9px;
            color: #64748b;
        }

        .sheet-footer .confidential-notice {
            color: #b91c1c;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        /* ── Strict A4 Single-Page Print Rules ── */
        @page {
            size: A4 portrait;
            margin: 8mm 10mm 8mm 10mm;
        }

        @media print {
            html, body {
                width: 100% !important;
                height: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                color: #000000 !important;
                font-size: 12px !important;
            }

            .pdf-toolbar {
                display: none !important;
            }

            .sheet-container {
                width: 100% !important;
                height: 100% !important;
                max-height: 280mm !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                border-radius: 0 !important;
                page-break-after: avoid !important;
                page-break-inside: avoid !important;
                overflow: hidden !important;
            }

            .answer-space-card {
                flex: 1 1 auto !important;
                margin-bottom: 6px !important;
            }

            .ruled-writing-lines {
                flex: 1 1 auto !important;
                min-height: 120px !important;
            }

            .signatures-grid {
                page-break-inside: avoid !important;
            }
        }
    </style>
</head>
<body>

    {{-- Floating Action Toolbar (Hidden during printing) --}}
    <div class="pdf-toolbar">
        <span><i class="bi bi-file-earmark-pdf-fill text-warning me-1"></i> Fatwa Answer Sheet <strong>#{{ $question->question_id }}</strong></span>
        <button type="button" class="btn-print-main" onclick="window.print()">
            <i class="bi bi-printer-fill"></i> Print / Save as PDF
        </button>
        <button type="button" onclick="adjustFontSize(1)">
            <i class="bi bi-zoom-in"></i> Zoom In
        </button>
        <button type="button" onclick="adjustFontSize(-1)">
            <i class="bi bi-zoom-out"></i> Zoom Out
        </button>
        <a href="{{ url()->previous() ?: route('admin.questions.index') }}" title="Return to Question Portal">
            <i class="bi bi-arrow-left"></i> Return
        </a>
    </div>

    {{-- Main Printable Sheet Container --}}
    <div class="sheet-container" id="printableSheet">

        {{-- Institutional Header --}}
        <header class="inst-header">
            <div class="inst-brand">
                @php
                    $logoPath = file_exists(public_path('assets/logo/logoblueNew.svg'))
                        ? asset('assets/logo/logoblueNew.svg')
                        : (file_exists(public_path('assets/logo/Darul-Ifta-Logo.png')) ? asset('assets/logo/Darul-Ifta-Logo.png') : null);
                @endphp
                @if($logoPath)
                    <img src="{{ $logoPath }}" alt="Darul Ifta Kauzariyya Logo" class="inst-logo">
                @else
                    <div style="width: 44px; height: 44px; background: #1e4d2b; color: #fff; border-radius: 6px; display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: bold;">
                        ك
                    </div>
                @endif
                <div class="inst-title">
                    <h1>Darul Ifta Kauzariyya</h1>
                    <div class="arabic-sub">دار الإفتاء الكوثرية — كيرالا</div>
                    <span class="sheet-badge">Official Fatwa Answer Writing Sheet · ഫത്‌വ രേഖ</span>
                </div>
            </div>

            {{-- Dynamic QR Code with Secure Role Routing --}}
            <div class="header-qr-box">
                @php
                    $qrTargetUrl = route('fatwa.workflow.qr', $question->question_id ?: $question->id);
                    $qrDataUri = \App\Services\QrCodeService::generateSvgDataUri($qrTargetUrl, 90);
                @endphp
                <img src="{{ $qrDataUri }}" alt="QR Code for Fatwa Workflow">
                <div class="qr-label">Scan Workflow</div>
                <div class="qr-sub">Authorized Scholars</div>
            </div>
        </header>

        {{-- Inquiry Metadata Bar (Strictly Anonymous / No Personal Information) --}}
        <div class="meta-strip">
            <div class="meta-item">
                <span class="meta-label">Reference Number</span>
                <span class="meta-value">#{{ $question->question_id }}</span>
            </div>
            <div class="meta-item">
                <span class="meta-label">Date Submitted</span>
                <span class="meta-value">{{ $question->created_at ? $question->created_at->format('d M Y') : now()->format('d M Y') }}</span>
            </div>
            <div class="meta-item">
                <span class="meta-label">Madhab / Category</span>
                <span class="meta-value">{{ $question->madhab?->name ?? 'Common' }} · {{ $question->category?->name ?? 'General' }}</span>
            </div>
            <div class="meta-item">
                <span class="meta-label">Status &amp; Mufti</span>
                <span class="meta-value text-success">
                    {{ ucfirst($question->status) }} · {{ $question->assignedMufti?->name ?? 'Unassigned' }}
                </span>
            </div>
        </div>

        {{-- Question Details Section: Short Question, Full Question & Questioner Location --}}
        @php
            // 1. Language and script detection
            $fullQuestionText = (string)($question->body ?: $question->title);
            $combinedText = $question->title . ' ' . $fullQuestionText;
            $isMalayalam = preg_match('/[\x{0D00}-\x{0D7F}]/u', $combinedText);
            $isArabic = preg_match('/[\x{0600}-\x{06FF}]/u', $combinedText);
            $langClass = $isMalayalam ? 'lang-malayalam' : ($isArabic ? 'lang-arabic' : '');

            // 2. Safe sanitization of full question while preserving Malayalam/Arabic typography
            $hasHtml = strip_tags($fullQuestionText) !== $fullQuestionText;
            $cleanFullQuestion = $hasHtml 
                ? strip_tags($fullQuestionText, '<p><br><b><strong><i><em><u><ul><ol><li><blockquote>')
                : nl2br(e($fullQuestionText));

            // 3. Questioner Country & General Location extraction (Strictly NO PII)
            $user = $question->user;
            $country = $user?->country ? trim((string)$user->country) : null;
            $place = null;
            if ($user) {
                $district = trim((string)$user->district);
                $state = trim((string)$user->state);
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
        @endphp

        <div class="section-card">
            <div class="section-title-bar">
                <span><i class="bi bi-chat-square-quote-fill me-1 text-success"></i> Question Details (ചോദ്യ വിവരണം)</span>
                @if($locationText)
                    <span style="font-size: 10px; font-weight: 700; color: #166534; background: #dcfce7; padding: 1px 7px; border-radius: 4px;">
                        <i class="bi bi-geo-alt-fill text-danger me-0.5"></i> {{ $locationText }}
                    </span>
                @else
                    <span style="font-size: 9.5px; font-weight: normal; color: #64748b;">Confidential Scholar Document</span>
                @endif
            </div>

            <div class="section-content">
                {{-- 1. Short Question (വിഷയം / ചുരുക്ക രൂപം) --}}
                <div class="q-sub-block">
                    <div class="q-label">
                        <i class="bi bi-tag-fill text-success" style="font-size: 9px;"></i>
                        <span>Short Question / വിഷയം:</span>
                    </div>
                    <div class="short-q-box {{ $langClass }}">
                        {{ $question->title ?: '—' }}
                    </div>
                </div>

                {{-- 2. Full Question (പൂർണ്ണമായ ചോദ്യം) --}}
                <div class="q-sub-block">
                    <div class="q-label">
                        <i class="bi bi-text-paragraph text-success" style="font-size: 9px;"></i>
                        <span>Full Question (പൂർണ്ണമായ ചോദ്യം):</span>
                    </div>
                    <div class="full-q-box {{ $langClass }}">
                        {!! $cleanFullQuestion !!}
                    </div>
                </div>

                {{-- 3. Questioner Location Details (if present) --}}
                @if($locationText)
                    <div class="location-strip">
                        <span class="loc-badge">
                            <i class="bi bi-geo-alt-fill text-danger"></i> Questioner Location:
                        </span>
                        <span class="loc-val">{{ $locationText }}</span>
                        <span class="anon-note">Anonymous · Confidential</span>
                    </div>
                @endif
            </div>
        </div>

        {{-- Fatwa Answer Writing Space (Ruled Paper with Watermark) --}}
        <div class="answer-space-card">
            <div class="answer-space-header">
                <span><i class="bi bi-pencil-square me-1"></i> Scholarly Ruling &amp; Fatwa Answer Writing Space</span>
                <span style="font-size: 9.5px; color: #bbf7d0;">For Mufti Official Use Only</span>
            </div>

            <div class="bismillah-row">
                بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ · الْجَوَابُ وَبِاللَّهِ التَّوْفِيقُ
            </div>

            <div class="ruled-writing-lines">
                <div class="writing-watermark">دار الإفتاء</div>
            </div>

            {{-- Mufti & Verifier Signature Strip --}}
            <div class="signatures-grid">
                <div class="sig-box">
                    <div class="sig-role-title">
                        <i class="bi bi-person-check-fill me-1"></i> Drafted By (Assigned Mufti)
                    </div>
                    <div class="sig-line">
                        <span>Name: {{ $question->assignedMufti?->name ?? '....................................' }}</span>
                        <span>Sign &amp; Date: ........................</span>
                    </div>
                </div>

                <div class="sig-box">
                    <div class="sig-role-title">
                        <i class="bi bi-patch-check-fill me-1"></i> Verified &amp; Approved By (Ifta Board)
                    </div>
                    <div class="sig-line">
                        <span>Name: {{ $question->approver?->name ?? 'Authorized Scholar' }}</span>
                        <span>Sign &amp; Seal: ........................</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Footer with Confidentiality Notice and System Metadata --}}
        <footer class="sheet-footer">
            <div class="confidential-notice">
                <i class="bi bi-shield-fill-exclamation me-1"></i> Strict Internal Confidentiality · Contains No Questioner Personal Data
            </div>
            <div>
                Inquiry #{{ $question->question_id }} · Darul Ifta Kauzariyya Portal (daruliftakauzariyya.com)
            </div>
        </footer>

    </div>

    {{-- Auto Print Trigger & Font Zoom Script --}}
    <script>
        let currentZoom = 1;
        function adjustFontSize(delta) {
            currentZoom += delta * 0.08;
            if (currentZoom < 0.75) currentZoom = 0.75;
            if (currentZoom > 1.35) currentZoom = 1.35;
            document.querySelectorAll('.full-q-box, .short-q-box').forEach(el => {
                el.style.fontSize = (12.5 * currentZoom) + 'px';
            });
        }

        // Auto-print when loaded with ?print=1 parameter
        @if(request()->boolean('print', true))
            window.addEventListener('load', function() {
                setTimeout(function() {
                    window.print();
                }, 600);
            });
        @endif
    </script>
</body>
</html>
