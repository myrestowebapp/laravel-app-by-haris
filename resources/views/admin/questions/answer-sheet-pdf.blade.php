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
            line-height: 1.6;
            font-size: 13.5px;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* ── Typography & Language Classes ── */
        .lang-malayalam {
            font-family: 'Noto Serif Malayalam', 'Noto Sans', serif !important;
            line-height: 1.95 !important;
            font-size: 1.05em;
        }

        .lang-arabic {
            font-family: 'Noto Naskh Arabic', 'Amiri', serif !important;
            direction: rtl;
            text-align: right;
            line-height: 2.1 !important;
            font-size: 1.15em;
        }

        .lang-urdu {
            font-family: 'Noto Nastaliq Urdu', 'Noto Naskh Arabic', serif !important;
            direction: rtl;
            text-align: right;
            line-height: 2.3 !important;
            font-size: 1.12em;
        }

        /* ── Floating Toolbar (Hidden when printing) ── */
        .pdf-toolbar {
            position: fixed;
            top: 15px;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(15, 23, 42, 0.94);
            backdrop-filter: blur(10px);
            padding: 10px 24px;
            border-radius: 50px;
            display: flex;
            align-items: center;
            gap: 14px;
            color: #fff;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
            z-index: 9999;
            font-size: 13px;
        }

        .pdf-toolbar button, .pdf-toolbar a {
            background: rgba(255, 255, 255, 0.15);
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.25);
            padding: 6px 16px;
            border-radius: 20px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-weight: 600;
            font-size: 12.5px;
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

        /* ── Paper Simulation & Print Layout ── */
        .sheet-container {
            width: 210mm;
            min-height: 297mm;
            margin: 75px auto 40px auto;
            background: #ffffff;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            border-radius: 4px;
            padding: 14mm 16mm;
            display: flex;
            flex-direction: column;
            position: relative;
        }

        /* ── Institutional Header ── */
        .inst-header {
            border-bottom: 2.5px solid #1e4d2b;
            padding-bottom: 12px;
            margin-bottom: 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .inst-brand {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .inst-logo {
            width: 58px;
            height: 58px;
            object-fit: contain;
        }

        .inst-title h1 {
            font-size: 19px;
            font-weight: 800;
            color: #1e4d2b;
            letter-spacing: -0.2px;
            text-transform: uppercase;
            margin-bottom: 2px;
        }

        .inst-title .arabic-sub {
            font-family: 'Amiri', 'Noto Naskh Arabic', serif;
            font-size: 15px;
            color: #15803d;
            font-weight: 700;
            direction: rtl;
        }

        .inst-title .sheet-badge {
            display: inline-block;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            background: #f0fdf4;
            color: #166534;
            border: 1px solid #bbf7d0;
            padding: 2px 8px;
            border-radius: 4px;
            margin-top: 3px;
        }

        /* ── Prominent QR Code in Header ── */
        .header-qr-box {
            text-align: center;
            background: #ffffff;
            padding: 6px;
            border: 1.5px solid #e2e8f0;
            border-radius: 8px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.04);
            flex-shrink: 0;
        }

        .header-qr-box img {
            width: 82px;
            height: 82px;
            display: block;
            margin: 0 auto;
        }

        .header-qr-box .qr-label {
            font-size: 8.5px;
            font-weight: 700;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-top: 3px;
        }

        .header-qr-box .qr-sub {
            font-size: 7.5px;
            color: #94a3b8;
        }

        /* ── Inquiry Meta Grid ── */
        .meta-strip {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 14px;
            margin-bottom: 16px;
        }

        .meta-item {
            display: flex;
            flex-direction: column;
        }

        .meta-label {
            font-size: 9.5px;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.4px;
            margin-bottom: 2px;
        }

        .meta-value {
            font-size: 12.5px;
            font-weight: 700;
            color: #0f172a;
        }

        .meta-badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            color: #047857;
            background: #d1fae5;
            padding: 2px 8px;
            border-radius: 12px;
            width: fit-content;
        }

        /* ── Section Cards ── */
        .section-card {
            border: 1.5px solid #e2e8f0;
            border-radius: 8px;
            margin-bottom: 16px;
            background: #fff;
            overflow: hidden;
            page-break-inside: avoid;
        }

        .section-title-bar {
            background: #f1f5f9;
            border-bottom: 1.5px solid #e2e8f0;
            padding: 7px 14px;
            font-weight: 700;
            font-size: 12px;
            color: #1e293b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .section-content {
            padding: 12px 14px;
        }

        .question-title-text {
            font-weight: 700;
            font-size: 14px;
            color: #0f172a;
            margin-bottom: 8px;
            padding-bottom: 6px;
            border-bottom: 1px dashed #cbd5e1;
        }

        .question-body-text {
            color: #1e293b;
            font-size: 13px;
            white-space: pre-wrap;
            word-break: break-word;
        }

        /* ── Answer Writing Space ── */
        .answer-space-card {
            border: 1.5px solid #1e4d2b;
            border-radius: 8px;
            margin-bottom: 16px;
            flex-grow: 1;
            display: flex;
            flex-direction: column;
            background: #ffffff;
        }

        .answer-space-header {
            background: #1e4d2b;
            color: #ffffff;
            padding: 8px 14px;
            font-weight: 700;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .bismillah-row {
            font-family: 'Amiri', 'Noto Naskh Arabic', serif;
            font-size: 15px;
            font-weight: 700;
            text-align: center;
            padding: 8px 0;
            color: #1e4d2b;
            border-bottom: 1px dashed #cbd5e1;
            direction: rtl;
        }

        /* Ruled lines for clean handwriting */
        .ruled-writing-lines {
            min-height: 380px;
            background-image: repeating-linear-gradient(
                transparent,
                transparent 31px,
                #e2e8f0 31px,
                #e2e8f0 32px
            );
            background-position: 0 10px;
            padding: 10px 14px;
            position: relative;
        }

        .writing-watermark {
            position: absolute;
            top: 45%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-family: 'Amiri', serif;
            font-size: 55px;
            color: rgba(30, 77, 43, 0.04);
            pointer-events: none;
            direction: rtl;
            user-select: none;
        }

        /* ── Signature & Authentication Section ── */
        .signatures-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            padding: 14px 16px;
            border-top: 1.5px solid #cbd5e1;
            margin-top: auto;
            background: #f8fafc;
            page-break-inside: avoid;
        }

        .sig-box {
            border: 1px dashed #cbd5e1;
            border-radius: 6px;
            padding: 10px 12px;
            background: #ffffff;
        }

        .sig-role-title {
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.4px;
            margin-bottom: 24px;
        }

        .sig-line {
            border-top: 1px solid #0f172a;
            padding-top: 4px;
            display: flex;
            justify-content: space-between;
            font-size: 11px;
            font-weight: 600;
            color: #1e293b;
        }

        /* ── Footer ── */
        .sheet-footer {
            margin-top: 12px;
            padding-top: 8px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 9.5px;
            color: #64748b;
        }

        .sheet-footer .confidential-notice {
            color: #b91c1c;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* ── Strict Print Rules ── */
        @media print {
            body {
                background: #ffffff !important;
                color: #000000 !important;
            }

            .pdf-toolbar {
                display: none !important;
            }

            .sheet-container {
                width: 100% !important;
                min-height: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                border-radius: 0 !important;
            }

            @page {
                size: A4 portrait;
                margin: 12mm 14mm 12mm 14mm;
            }

            .page-break {
                page-break-before: always;
            }
        }
    </style>
</head>
<body>

    {{-- Floating Action Toolbar --}}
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
        <a href="{{ route('admin.questions.show', $question) }}" title="Return to Question Dossier">
            <i class="bi bi-arrow-left"></i> Return
        </a>
    </div>

    {{-- Main Printable Sheet --}}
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
                    <div style="width: 48px; height: 48px; background: #1e4d2b; color: #fff; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 22px; font-weight: bold;">
                        ك
                    </div>
                @endif
                <div class="inst-title">
                    <h1>Darul Ifta Kauzariyya</h1>
                    <div class="arabic-sub">دار الإفتاء الكوثرية — كيرالا</div>
                    <span class="sheet-badge">Official Fatwa Answer Writing Sheet · ഫത്‌വ രേഖ</span>
                </div>
            </div>

            {{-- Prominent Dynamic QR Code with Role Routing --}}
            <div class="header-qr-box">
                @php
                    $qrTargetUrl = route('fatwa.workflow.qr', $question->question_id);
                    $qrDataUri = \App\Services\QrCodeService::generateSvgDataUri($qrTargetUrl, 120);
                @endphp
                <img src="{{ $qrDataUri }}" alt="QR Code for Fatwa Workflow">
                <div class="qr-label">Scan Workflow</div>
                <div class="qr-sub">Authorized Scholars</div>
            </div>
        </header>

        {{-- Inquiry Metadata Bar (Strictly Anonymous / No Questioner Personal Data) --}}
        <div class="meta-strip">
            <div class="meta-item">
                <span class="meta-label">Reference Number</span>
                <span class="meta-value">#{{ $question->question_id }}</span>
            </div>
            <div class="meta-item">
                <span class="meta-label">Acceptance Date</span>
                <span class="meta-value">{{ $question->updated_at ? $question->updated_at->format('d M Y') : now()->format('d M Y') }}</span>
            </div>
            <div class="meta-item">
                <span class="meta-label">Madhab / Category</span>
                <span class="meta-value">{{ $question->madhab?->name ?? 'Common' }} · {{ $question->category?->name ?? 'General' }}</span>
            </div>
            <div class="meta-item">
                <span class="meta-label">Assigned Mufti</span>
                <span class="meta-value text-success">
                    {{ $question->assignedMufti?->name ?? 'Pending Assignment' }}
                </span>
            </div>
        </div>

        {{-- Question Section --}}
        @php
            $isMalayalam = preg_match('/[\x{0D00}-\x{0D7F}]/u', ($question->title . ' ' . $question->question));
            $isArabic = preg_match('/[\x{0600}-\x{06FF}]/u', ($question->title . ' ' . $question->question));
            $langClass = $isMalayalam ? 'lang-malayalam' : ($isArabic ? 'lang-arabic' : '');
        @endphp

        <div class="section-card">
            <div class="section-title-bar">
                <span><i class="bi bi-chat-square-quote-fill me-1"></i> Question Details (ചോദ്യ വിവരണം)</span>
                <span style="font-size: 10px; font-weight: normal; color: #64748b;">Confidential Scholar Document</span>
            </div>
            <div class="section-content">
                @if($question->title)
                    <div class="question-title-text {{ $langClass }}">
                        {{ $question->title }}
                    </div>
                @endif
                <div class="question-body-text {{ $langClass }}">
                    {!! nl2br(e($question->question)) !!}
                </div>
            </div>
        </div>

        {{-- Fatwa Answer Writing Space --}}
        <div class="answer-space-card">
            <div class="answer-space-header">
                <span><i class="bi bi-pencil-square me-1"></i> Scholarly Ruling & Fatwa Answer Writing Space</span>
                <span style="font-size: 10px; color: #bbf7d0;">For Mufti Official Use Only</span>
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
                        <span>Sign & Date: ........................</span>
                    </div>
                </div>

                <div class="sig-box">
                    <div class="sig-role-title">
                        <i class="bi bi-patch-check-fill me-1"></i> Verified & Approved By (Ifta Board)
                    </div>
                    <div class="sig-line">
                        <span>Name: {{ $question->approver?->name ?? 'Authorized Scholar' }}</span>
                        <span>Sign & Seal: ........................</span>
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
            document.querySelectorAll('.question-body-text, .question-title-text').forEach(el => {
                el.style.fontSize = (13.5 * currentZoom) + 'px';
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
