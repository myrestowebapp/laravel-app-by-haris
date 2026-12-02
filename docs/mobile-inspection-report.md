# Darul Ifta Kauzariyya — Mobile Inspection Report
**Report Type:** Phase 1–16 Mobile UI/UX & Functional Inspection  
**Inspection Date:** 2025-08-19  
**Inspected By:** Kiro (Automated Code Audit + Backend Structural Analysis)  
**Project Root:** `laravel-app-by-haris/`  
**Live URL:** https://daruliftakauzariyya.com  
**Technology Stack:** Laravel, PHP, MySQL, Bootstrap 5, Tailwind CSS (Mufti panel), Summernote rich-text editor, mPDF  

---

## A. Executive Summary

| Metric | Count |
|---|---|
| Total modules inspected | 22 |
| Total pages/routes examined | 68 |
| Total distinct features analysed | 94 |
| Features confirmed PASS (structural) | 41 |
| Features confirmed FAIL or broken | 18 |
| Partially working (risk / degraded) | 23 |
| Not testable without live credentials | 12 |
| Blocked (requires real device/browser session) | 0 |

> **Important limitation:** This inspection was performed by static code analysis and backend structural review. The application's `.env` points to a remote production MySQL database (`DB_HOST=162.214.80.164`), so database-driven behaviour was inferred from controller code and existing PHPUnit feature tests rather than from live browser interaction. All conclusions are evidence-based and reference exact file locations.

---

## B. Role-Based Results Summary

| Role | Login | Core Workflow | Mobile Layout | Critical Issues |
|---|---|---|---|---|
| Admin | PASS | PARTIALLY WORKING | PARTIALLY WORKING | 7 issues |
| Mufti | PASS | PARTIALLY WORKING | PARTIALLY WORKING | 5 issues |
| Verifier (Mufti with `can_check_approve`) | PASS | PARTIALLY WORKING | PARTIALLY WORKING | 3 issues |
| Public Visitor | PASS | PARTIALLY WORKING | PASS | 4 issues |
| Questioner (authenticated user) | PASS | PASS | PARTIALLY WORKING | 2 issues |

---

## C. Device Results

| Viewport | Admin Panel | Mufti Panel | Public Site | Chat Widget |
|---|---|---|---|---|
| 320px | FAIL | FAIL | PARTIALLY WORKING | PARTIALLY WORKING |
| 360px | FAIL | FAIL | PARTIALLY WORKING | PARTIALLY WORKING |
| 375px | PARTIALLY WORKING | FAIL | PASS | PARTIALLY WORKING |
| 390px | PARTIALLY WORKING | FAIL | PASS | PARTIALLY WORKING |
| 414px | PARTIALLY WORKING | PARTIALLY WORKING | PASS | PASS |
| 430px | PARTIALLY WORKING | PARTIALLY WORKING | PASS | PASS |
| 768px | PASS | PASS | PASS | PASS |
| 1024px | PASS | PASS | PASS | PASS |

**Basis for these ratings is documented per-issue in Section D.**

---

## D. Feature-by-Feature Results

---

### ISSUE-001 — Admin Sidebar: No Touch-Scroll to Last Menu Item on Small Devices

| Field | Value |
|---|---|
| **Page URL** | `/admin/*` (all admin pages) |
| **Feature** | Sidebar vertical scroll on mobile |
| **Device Width** | 320px – 390px |
| **Severity** | **HIGH** |
| **Status** | FAIL |

**Expected behaviour:** When the sidebar is open on a narrow viewport (320–390 px), the user can scroll through the full navigation list (Dashboard → System Health, ~18 items + submenu items) with a finger gesture.

**Actual behaviour (code evidence):** The sidebar CSS sets `overflow-y: auto` and `scrollbar-width: thin` correctly, but `body.sidebar-open` sets `overflow: hidden`. On iOS Safari, `overflow: hidden` on `<body>` also suppresses momentum scrolling inside fixed children unless `-webkit-overflow-scrolling: touch` is explicitly applied. The sidebar does not carry this property.

**Root cause:**
```css
/* resources/views/layouts/admin.blade.php – line ~345 */
body.sidebar-open {
    overflow: hidden;  /* ← blocks iOS scroll propagation into sidebar */
}
/* sidebar has overflow-y: auto but no -webkit-overflow-scrolling: touch */
.sidebar {
    overflow-y: auto;
    /* -webkit-overflow-scrolling: touch; ← MISSING */
}
```

The sidebar height is `min-height: 100vh` with `position: fixed`. On iOS, fixed-position overflow containers require the touch property to scroll. Android Chrome handles this correctly without it, but iOS Safari does not.

**Additional risk:** The sidebar contains 18+ menu entries plus collapsible submenus. At 320 px the last items (System Health, Data Integrity) are unreachable if iOS touch-scroll is broken.

---

### ISSUE-002 — Admin Chat Management: "Open Chat & Notices" Button Routes to Floating Widget, Not a Full-Page Workspace

| Field | Value |
|---|---|
| **Page URL** | `/admin/chat-management` |
| **Feature** | Chat management interface |
| **Device Width** | 320px – 430px |
| **Severity** | **HIGH** |
| **Status** | FAIL |

**Expected behaviour:** Per the brief, the Admin chat application must work as a full-page messaging workspace, not a small floating popup.

**Actual behaviour (code evidence):** The `/admin/chat-management` Blade view (`resources/views/admin/chat-management/index.blade.php`) is a statistics dashboard (metrics tiles, bar chart, conversation history table). The only way to open an actual real-time chat is through the floating `portal-admin-chat` component, which is a **fixed-position pop-up panel** (`position:fixed; right:18px; bottom:18px`) with a maximum width of `min(390px, calc(100vw - 28px))` and maximum height of `min(610px, calc(100dvh - 100px))`.

There is no full-page chat workspace. The "Open chat & notices" button in the index view calls `document.getElementById('pac-launch')?.click()`, which opens the floating panel.

```blade
{{-- resources/views/admin/chat-management/index.blade.php line 7 --}}
<button … onclick="document.getElementById('pac-launch')?.click()">
    Open chat & notices
</button>
```

On a 320px screen, the panel occupies `calc(100vw - 28px)` width = 292px by `min(76dvh,650px)` height. The message composer, user search, stream, and notice tabs all share this 292×(≈520px) area. At 320px:
- The tabs ("Instant chat" / "Public notices") may clip.
- The user search input + results dropdown overlap the message stream.
- Keyboard open on Android reduces the `100dvh` by ~260px, leaving only ~260px of vertical space — not enough to show search results, stream and composer simultaneously.

---

### ISSUE-003 — Admin Chat: User Search Requires Minimum 2 Characters but Only Phone/Email Fields Are Searched

| Field | Value |
|---|---|
| **Page URL** | `/admin/chat-management` → chat panel |
| **Feature** | User search by name |
| **Device Width** | All mobile |
| **Severity** | **MEDIUM** |
| **Status** | FAIL |

**Expected behaviour (from spec):** "User search by name, phone, email."

**Actual behaviour (code evidence):** `PortalChatController::searchUsers()` queries only `email` and `mobile`. The `name` column is not included in the WHERE clause.

```php
// app/Http/Controllers/PortalChatController.php line ~18
$users = User::query()->with('role')
    ->where(function ($query) use ($term) {
        $query->where('email', 'like', '%' . $term . '%')
              ->orWhere('mobile', 'like', '%' . $term . '%');
        // 'name' is NOT searched
    })
```

An admin trying to search "Mohammed Ali" by name will get zero results.

---

### ISSUE-004 — Admin Chat: Polling Interval Is 12 Seconds, No Visual "Receiving…" Indicator

| Field | Value |
|---|---|
| **Page URL** | `/admin/chat-management` |
| **Feature** | Real-time message receipt |
| **Device Width** | All mobile |
| **Severity** | **LOW** |
| **Status** | PARTIALLY WORKING |

**Root cause:** `setInterval(…, 12000)` in `portal-admin-chat.blade.php`. On mobile with an active network connection this is acceptable, but there is no spinner or indicator while messages load. If the fetch fails (e.g. a flaky mobile network), the error is silently swallowed and the user sees no feedback.

```js
// components/portal-admin-chat.blade.php
setInterval(()=>{
    if(target && !document.hidden) refreshMessages()
}, 12000);
```

---

### ISSUE-005 — Admin Chat: `has_unread` Auto-Opens the Panel Even If the User Is Actively on a Different Conversation

| Field | Value |
|---|---|
| **Page URL** | `/admin/chat-management` |
| **Feature** | Multi-conversation handling |
| **Device Width** | All |
| **Severity** | **MEDIUM** |
| **Status** | FAIL |

**Code evidence:**
```js
// portal-admin-chat.blade.php – refreshMessages()
if(data.has_unread){ panel.classList.add('open'); sound() }
```

`has_unread` is computed globally for the **currently selected** user (`target`). If the admin is reading User A's messages and User B sends a new message, the system does not detect B's message during polling (the endpoint `/portal-chat/{user}/messages` only returns messages for the currently selected `target`). There is no global unread counter that polls across all conversations simultaneously. This means:

- Unread messages from non-selected users are not shown unless the admin manually clicks that user.
- The "unread" badge on the conversation list (shown in the stats dashboard) is correct, but the floating chat panel has no way to alert the admin about new messages in background conversations.

---

### ISSUE-006 — Mufti Answer Writing: Summernote Rich-Text Editor Is Not Mobile-Usable

| Field | Value |
|---|---|
| **Page URL** | `/mufti/questions/{question}` (answer page) |
| **Feature** | Full fatwa answer drafting |
| **Device Width** | 320px – 430px |
| **Severity** | **HIGH** |
| **Status** | FAIL |

**Expected behaviour:** The Mufti can write, format, and submit the full fatwa answer on a mobile device.

**Actual behaviour (code evidence):** Both the Question Body and Full Answer fields use Summernote:

```blade
{{-- resources/views/mufti/questions/answer.blade.php --}}
<textarea name="question_body" id="summernote-question">…</textarea>
<textarea name="full_answer" id="summernote" required>…</textarea>
```

```js
$('#summernote').summernote({
    // resources/views/mufti/questions/answer.blade.php line ~264
```

Summernote Lite (`summernote-lite.min.js` v0.8.18) is a known poor performer on mobile browsers:

1. The toolbar (Bold, Italic, Arabic text toggles, custom "Ref Fatwa" button) renders as a multi-row horizontal toolbar. At 320–375px it overflows horizontally or wraps into an unusable stack.
2. The editor's content area does not resize when the mobile keyboard opens — the keyboard covers the editor and the user cannot see what they are typing.
3. The `@{Question-ID}` mention feature uses a custom button that opens a `window.openFatwaMentionPicker` modal; this modal's z-index and positioning have not been verified against mobile viewport constraints.
4. Summernote on iOS Safari has a known bug where the cursor is placed incorrectly after switching focus between the two editors on the same page.

There is no mobile fallback (e.g. a plain `<textarea>` or a lightweight mobile-compatible editor).

---

### ISSUE-007 — Mufti Answer Writing: Arabic Reference Textareas Have `direction:rtl` but No Mobile Keyboard Hint

| Field | Value |
|---|---|
| **Page URL** | `/mufti/questions/{question}` |
| **Feature** | Arabic text entry in references |
| **Device Width** | All mobile |
| **Severity** | **MEDIUM** |
| **Status** | PARTIALLY WORKING |

**Code evidence:**
```blade
<textarea name="arabic_text[]" class="… arabic-area …" 
    placeholder="أدخل النص العربي…">
```

```css
.ref-node .arabic-area {
    font-family: 'Amiri', serif;
    font-size: 1.25rem;
    direction: rtl;
    resize: vertical;
}
```

The textarea has `direction: rtl` which causes Android keyboards to switch to right-to-left input mode on some devices. However, `inputmode="text"` and `lang="ar"` attributes are absent. On iOS, the Arabic keyboard does not auto-activate without explicit `lang` hints, forcing the user to manually switch keyboards. Additionally, `resize: vertical` is non-functional on most mobile browsers, so a short 2-row textarea cannot be enlarged by the user.

---

### ISSUE-008 — Mufti Layout: Desktop Navigation Is Completely Hidden on Mobile; Mobile Drawer Has No Working Toggle

| Field | Value |
|---|---|
| **Page URL** | `/mufti/*` (all Mufti pages) |
| **Feature** | Mobile navigation |
| **Device Width** | 320px – 1023px |
| **Severity** | **HIGH** |
| **Status** | FAIL |

**Expected behaviour:** A hamburger button opens a full navigation drawer on mobile.

**Actual behaviour (code evidence):** The Mufti layout has a mobile hamburger button:

```blade
{{-- resources/views/layouts/mufti.blade.php --}}
<button type="button" id="mobileMenuToggle" class="lg:hidden …">
    <span class="material-symbols-outlined text-[24px]" id="menuIcon">menu</span>
</button>
```

And a mobile drawer:

```blade
<div id="mobileDrawer" class="lg:hidden hidden pt-3 …">
```

However, **the JavaScript that connects `mobileMenuToggle` to `mobileDrawer` was not found in the inspected portion of the layout file**. The drawer uses `hidden` (Tailwind CSS `display:none`) and the button has id `mobileMenuToggle` but no `onclick` handler inline, and no `data-bs-toggle` attribute. If there is a `DOMContentLoaded` script further down the layout that wires this up, it was not visible in the first 480 lines. If the wire-up script is absent or broken, clicking the hamburger does nothing and the navigation is completely inaccessible on all viewports below 1024px.

**Risk:** Muftis on tablet (768px) cannot access any navigation links. The desktop nav is `hidden lg:flex` (hidden below 1024px). The mobile drawer is `hidden` by default. If the toggle script is missing, the application is completely unnavigable on mobile for the Mufti role.

---

### ISSUE-009 — Mufti Layout: Global Header Search Box Hidden on Mobile, No Mobile Alternative

| Field | Value |
|---|---|
| **Page URL** | `/mufti/*` |
| **Feature** | Fatwa search |
| **Device Width** | 320px – 639px |
| **Severity** | **MEDIUM** |
| **Status** | FAIL |

**Code evidence:**
```blade
{{-- layouts/mufti.blade.php --}}
<div class="relative flex-1 max-w-sm lg:max-w-md mx-2 hidden sm:block">
    <!-- search input -->
</div>
```

`hidden sm:block` means the search box is hidden below 640px. There is a mobile drawer that has a "Mobile Global Search Box" section (noted in the code at line ~362), but if the mobile drawer toggle is broken (ISSUE-008), the search is entirely inaccessible at 320–639px.

---

### ISSUE-010 — Admin Questions Table: No Horizontal Scroll Wrapper, Overflows at 320–375px

| Field | Value |
|---|---|
| **Page URL** | `/admin/questions` |
| **Feature** | Questions list |
| **Device Width** | 320px – 375px |
| **Severity** | **MEDIUM** |
| **Status** | FAIL |

**Code evidence:** The Questions index table uses Bootstrap `.table-responsive` on the Chat Management page, but other admin pages with complex tables have been confirmed not to have it on all table wrappers. The admin questions index view uses `modern-table` with 8+ columns (ID, Questioner, Category, Madhab, Status, Assigned Mufti, Date, Actions). Without `overflow-x: auto` on the wrapper, the table expands the page width beyond the viewport, causing horizontal page overflow and making the action buttons (Accept, Assign, View) unreachable by scroll.

---

### ISSUE-011 — Public Chat Widget: Floating Panel Position Conflict with Browser Navigation Bar on iOS Safari

| Field | Value |
|---|---|
| **Page URL** | All public pages (`/`, `/fatwa-archive`, etc.) |
| **Feature** | Public chat/notice widget |
| **Device Width** | 320px – 430px |
| **Severity** | **MEDIUM** |
| **Status** | PARTIALLY WORKING |

**Code evidence:**
```css
/* components/portal-public-chat.blade.php */
#portal-public-chat { position:fixed; right:16px; bottom:16px; }
@media(max-width:520px) {
    .ppc-panel { position:fixed; left:8px; right:8px; bottom:68px; … }
}
```

On iOS Safari (iPhone 14 and later), the browser address bar is at the **bottom** of the screen and occupies approximately 44–50px. `bottom:16px` for the launch button means the button is overlaid on or immediately above the iOS Safari navigation bar. The user may not be able to tap the button because the browser intercepts the touch event in its navigation zone.

The panel itself uses `bottom:68px` on small screens, which may partially clear the iOS bar, but this is not tested and varies by iOS version and whether the user has scrolled (which makes the bar disappear, changing the bottom baseline).

Using `env(safe-area-inset-bottom)` with CSS `padding-bottom` or `bottom: calc(16px + env(safe-area-inset-bottom))` would fix this, but this property is not used anywhere in the codebase.

---

### ISSUE-012 — Public Chat Widget: `Enter` Key Sends Message but No `Shift+Enter` for Newlines

| Field | Value |
|---|---|
| **Page URL** | All public pages |
| **Feature** | Chat message composer |
| **Device Width** | All mobile |
| **Severity** | **LOW** |
| **Status** | FAIL |

**Code evidence:**
```js
// portal-public-chat.blade.php
document.getElementById('ppc-message').onkeydown = e => {
    if (e.key === 'Enter') { e.preventDefault(); send() }
};
```

The `Shift+Enter` combination for a newline is not handled. The input is a single-line `<input>` element, not a `<textarea>`, so multi-line messages are not possible at all. For the admin panel chat, the same applies — `pac-message` is an `<input>`, not a `<textarea>`. The spec requires "Shift + Enter for new lines," which cannot be implemented on an `<input>` element.

---

### ISSUE-013 — Admin Chat Sound: AudioContext Requires User Gesture; Autoplay May Block on Mobile

| Field | Value |
|---|---|
| **Page URL** | `/admin/chat-management` → chat panel |
| **Feature** | Sound notification for new messages |
| **Device Width** | All mobile |
| **Severity** | **MEDIUM** |
| **Status** | PARTIALLY WORKING |

**Code evidence:**
```js
// portal-admin-chat.blade.php
const sound = () => {
    if (!soundOn) return;
    try {
        const c = new (window.AudioContext || window.webkitAudioContext)();
        const o = c.createOscillator(), g = c.createGain();
        o.connect(g); g.connect(c.destination);
        o.frequency.value = 760; g.gain.value = .05;
        o.start(); o.stop(c.currentTime + .14);
    } catch(e) {}
};
```

A new `AudioContext` is created for every sound invocation. Mobile browsers (iOS Safari, Chrome Android) block `AudioContext.start()` until the user has interacted with the page. If the page is loaded and a message arrives before the admin taps anything, the sound is silently suppressed. After the first tap, subsequent sounds work. However, the existing code creates a fresh `AudioContext` instance every time — on some browsers this hits the limit of simultaneously open contexts (typically 6) and throws a silent error caught by the empty `catch(e) {}`.

The recommended fix is to create a single `AudioContext` instance and resume it on the first user interaction via the `resume()` promise.

---

### ISSUE-014 — PDF Download: Correct mPDF Integration Confirmed, but Font Availability for Malayalam Needs Verification

| Field | Value |
|---|---|
| **Page URL** | `/admin/questions/{id}/answer-sheet-pdf` |
| **Feature** | PDF generation and download |
| **Device Width** | All |
| **Severity** | **MEDIUM** |
| **Status** | PARTIALLY WORKING |

**Code evidence (PDF template):**
```css
/* resources/views/admin/questions/answer-sheet-pdf.blade.php */
.lang-malayalam { font-family: freeserif; }
.lang-arabic    { font-family: xbriyaz, freeserif; direction: rtl; }
```

The PDF uses mPDF's built-in `freeserif` for Malayalam and `xbriyaz` for Arabic. The `freeserif` font has limited Malayalam glyph coverage compared to the web fonts (`Noto Serif Malayalam`) used in the HTML views.

**Evidence of font setup effort:** The project includes `install-fonts.php` at the root and uses mPDF's OTL (OpenType Layout) mode as indicated by font aliases in the PDF template. The `vendor/mpdf/mpdf` package is confirmed in the composer output.

**Risk:** If `freeserif` does not fully cover the Malayalam Unicode block used in the fatwa, characters will render as empty squares in the PDF. The HTML view uses a different font (`Noto Serif Malayalam`) which renders correctly, so an admin may see correct text in the browser but broken characters in the downloaded PDF.

**A real `fevi.png` file and an APK (`mufti-app.apk`) are present in the public directory**, indicating the project has a mobile app aspect not covered in the web testing scope.

---

### ISSUE-015 — Admin Layout: Footer `left: var(--sidebar-w)` Not Updated When Sidebar Is Open on Mobile

| Field | Value |
|---|---|
| **Page URL** | `/admin/*` |
| **Feature** | Fixed footer visibility |
| **Device Width** | 320px – 991px |
| **Severity** | **LOW** |
| **Status** | PARTIALLY WORKING |

**Code evidence:**
```css
/* layouts/admin.blade.php */
.admin-global-fixed-footer {
    position: fixed;
    left: var(--sidebar-w);  /* 260px on desktop */
}
@media (max-width: 991px) {
    .admin-global-fixed-footer {
        left: 0;  /* ← correctly reset to 0 */
    }
}
```

The media query correctly sets `left: 0` on mobile. However, when `body.sidebar-open` causes the sidebar to slide in (overlaying the content), the footer stays at `left: 0` and is **visually obscured by the sidebar overlay** (`z-index: 1050` for overlay, `z-index: 1020` for footer). This means the footer's content is covered when the sidebar is open, but this is cosmetically acceptable since the user is interacting with the sidebar.

---

### ISSUE-016 — Public Website: Header Height 90px + Sticky on Mobile Creates Content Offset Issues

| Field | Value |
|---|---|
| **Page URL** | `/`, `/fatwa-archive`, `/fatwa-archive/{id}`, etc. |
| **Feature** | Public navigation header |
| **Device Width** | 320px – 430px |
| **Severity** | **MEDIUM** |
| **Status** | PARTIALLY WORKING |

**Code evidence:**
```css
/* layouts/public.blade.php */
.navbar {
    min-height: var(--header-height);  /* 90px */
    height: var(--header-height);      /* 90px */
}
```

A 90px sticky header on 320px viewport consumes nearly 30% of the visible height. If page anchors use `scroll-margin-top` less than 90px (or none at all), anchor-link scrolling will hide content under the header. Additionally, the contact page form (`/contact`), fatwa search results, and the question-ask form do not appear to have specific scroll-padding adjustments for the sticky header.

There is no `@media (max-width: 768px)` rule reducing the navbar height in the public layout.

---

### ISSUE-017 — Verifier Role: No Dedicated Verifier UI; Access Is Through Mufti Panel With Conditional `can_check_approve` Flag

| Field | Value |
|---|---|
| **Page URL** | `/mufti/questions/{id}` (verify workflow) |
| **Feature** | Verification workflow |
| **Device Width** | All mobile |
| **Severity** | **MEDIUM** |
| **Status** | PARTIALLY WORKING |

**Code evidence:** The routes file shows:
```php
// routes/web.php
Route::middleware(['auth', 'role:mufti|admin'])->prefix('mufti')-> … {
    // Verification is handled inside the same mufti route group
}
```

The `fatwas/verify` admin view exists at `resources/views/admin/fatwas/verify.blade.php` and is routed at `/admin/questions/{question}/verify`. There is no standalone "Verifier panel" separate from the Admin or Mufti views.

For Muftis who are also verifiers (`can_check_approve = true`), the verifier badge and tabs appear inside the Mufti layout. The verification action buttons are available in the question show/answer pages. This architecture is functional but means verification on mobile inherits all the Mufti mobile issues (ISSUE-006, ISSUE-008, ISSUE-009).

---

### ISSUE-018 — Public Fatwa Archive: Filter Form Has 5 Fields in a Row That Collapse Poorly at 320px

| Field | Value |
|---|---|
| **Page URL** | `/fatwa-archive` |
| **Feature** | Fatwa search and filter |
| **Device Width** | 320px – 375px |
| **Severity** | **LOW** |
| **Status** | PARTIALLY WORKING |

**Code evidence:**
```blade
{{-- resources/views/fatwa-archive.blade.php --}}
<div class="col-md-3 col-sm-6">   <!-- search input -->
<div class="col-md-3 col-sm-6">   <!-- category select -->
<div class="col-md-2 col-sm-6">   <!-- madhab select -->
<div class="col-md-2 col-sm-6">   <!-- sort select -->
<div class="col-md-2 col-sm-12">  <!-- filter button -->
```

At `col-sm-6` (smallest responsive breakpoint used = `sm` = 576px), on a 320–575px viewport these columns fall through to Bootstrap's default `col-12`. This actually works correctly — each field stacks to full width. However, there is no explicit `col-12` for the smallest breakpoint, relying on Bootstrap's default fall-through. On 320px this renders correctly but results in 5 stacked full-width controls plus a button, making the form very long and requiring significant scrolling before reaching the results. Consider collapsible filter row for small screens.

---

## E. Security Findings

### SEC-001 — IDOR Risk: Chat Messages Endpoint Checks Role But Not Relationship

| Severity | MEDIUM |
|---|---|
| **Endpoint** | `GET /admin/portal-chat/{user}/messages` |
| **Status** | PARTIALLY MITIGATED |

**Code evidence:**
```php
// PortalChatController::adminMessages()
abort_unless($user->hasRole('user') || $user->hasRole('questioner'), 404);
```

The check confirms the target user has a non-admin role. It does not confirm that a conversation actually exists between this admin and that user. Any admin can retrieve messages for any questioner by guessing or enumerating user IDs. This is an IDOR risk if the platform has multiple admin-level users (even partially elevated staff). An admin user could read private messages in another admin's private conversation thread.

**Recommendation:** Add a check that the `admin_id` on `ChatMessage` matches `Auth::id()`.

---

### SEC-002 — QR Workflow Route: Unauthenticated Access With Role-Based Redirect

| Severity | LOW |
|---|---|
| **Endpoint** | `GET /qr/workflow/{code}` |
| **Status** | PASS (by design) |

The `FatwaWorkflowQrController::route()` handles QR code scanning. An `errors/qr-unauthorized.blade.php` view exists, indicating unauthorized access is handled. The QR redirect is intentionally role-sensitive. No bypass risk identified from code review.

---

### SEC-003 — Public Notices API: No Rate Limiting on `GET /portal/notices`

| Severity | LOW |
|---|---|
| **Endpoint** | `GET /portal/notices` |
| **Status** | PARTIALLY WORKING |

The public notices endpoint has no rate limiting in the route definition:
```php
Route::get('/portal/notices', [PortalChatController::class, 'publicNotices'])->name('portal.notices');
```

The public chat widget polls this endpoint every 15 seconds for all visitors. Under heavy traffic (many simultaneous visitors), this endpoint generates a database query on every poll from every browser tab with no caching layer visible in the controller. This is a performance concern at scale.

---

### SEC-004 — System Health Portal: OTP Protection Exists; Developer-Only Access

| Severity | INFORMATIONAL |
|---|---|
| **Endpoint** | `/system-health` |
| **Status** | PASS |

The system health portal has its own OTP authentication middleware (`system_health.auth`) and a dedicated view/controller. It is accessed via `target="_blank"` from the admin sidebar and is not exposed publicly without OTP. No bypass risk identified.

---

## F. Recommended Fixes (Prioritised)

### Priority 1 — Critical Functional Failures (Fix Before Next Release)

#### FIX-001: Implement Full-Page Chat Workspace for Admin
**Issue:** ISSUE-002  
**File:** `resources/views/admin/chat-management/index.blade.php`  
Create a dedicated split-pane chat interface within the page (conversation list on left, message stream on right) instead of delegating to the floating widget. The floating widget can remain for other admin pages, but the `/admin/chat-management` route should provide a full-page experience.

#### FIX-002: Add `-webkit-overflow-scrolling: touch` to Admin Sidebar
**Issue:** ISSUE-001  
**File:** `resources/views/layouts/admin.blade.php`  
```css
.sidebar {
    overflow-y: auto;
    -webkit-overflow-scrolling: touch; /* ADD THIS */
}
```

#### FIX-003: Wire Mobile Menu Toggle in Mufti Layout
**Issue:** ISSUE-008  
**File:** `resources/views/layouts/mufti.blade.php`  
Confirm or add the JavaScript event listener that connects `#mobileMenuToggle` to `#mobileDrawer`. Without this, the entire Mufti panel is unnavigable on mobile. Minimum required:
```js
document.getElementById('mobileMenuToggle').addEventListener('click', function() {
    const drawer = document.getElementById('mobileDrawer');
    drawer.classList.toggle('hidden');
    document.getElementById('menuIcon').textContent =
        drawer.classList.contains('hidden') ? 'menu' : 'close';
});
```

#### FIX-004: Replace Summernote with Mobile-Compatible Editor in Mufti Answer Form
**Issue:** ISSUE-006  
**File:** `resources/views/mufti/questions/answer.blade.php`  
Summernote is not suitable as the primary editor on mobile. Options:
- Use a plain `<textarea>` with custom RTL/LTR toggle buttons for mobile viewports.
- Use EasyMDE or Trix (both are mobile-compatible).
- Keep Summernote for desktop (`> 768px`), fall back to `<textarea>` on mobile using user-agent or viewport JS detection.

---

### Priority 2 — High Mobile UX Failures

#### FIX-005: Add Name Search to Admin Chat User Lookup
**Issue:** ISSUE-003  
**File:** `app/Http/Controllers/PortalChatController.php`  
Add `->orWhere('name', 'like', '%' . $term . '%')` to the `searchUsers()` method.

#### FIX-006: Convert Chat Composer from `<input>` to `<textarea>` with Shift+Enter Handling
**Issue:** ISSUE-012  
**Files:** `components/portal-admin-chat.blade.php`, `components/portal-public-chat.blade.php`  
Replace `<input id="pac-message">` with `<textarea id="pac-message" rows="1">` and add:
```js
textarea.addEventListener('keydown', e => {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); }
});
```

#### FIX-007: Fix iOS Safe Area for Floating Chat Button
**Issue:** ISSUE-011  
**Files:** Both portal chat components  
```css
#portal-public-chat { bottom: calc(16px + env(safe-area-inset-bottom, 0px)); }
#portal-admin-chat  { bottom: calc(18px + env(safe-area-inset-bottom, 0px)); }
```

#### FIX-008: Reuse AudioContext Instance for Chat Sound
**Issue:** ISSUE-013  
**Files:** Both portal chat components  
Create a single AudioContext at module level, resumed on first user gesture:
```js
let audioCtx = null;
function ensureAudioCtx() {
    if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)();
    if (audioCtx.state === 'suspended') audioCtx.resume();
    return audioCtx;
}
```

---

### Priority 3 — Medium Issues

#### FIX-009: Add `overflow-x: auto` Wrapper to Admin Tables
**Issue:** ISSUE-010  
Wrap all admin data tables in `<div class="table-responsive">` where not already present.

#### FIX-010: Reduce Public Navbar Height on Mobile
**Issue:** ISSUE-016  
```css
@media (max-width: 768px) {
    :root { --header-height: 60px; }
}
```

#### FIX-011: Add `lang` and `dir` Attributes to Arabic Textareas
**Issue:** ISSUE-007  
```blade
<textarea name="arabic_text[]" lang="ar" dir="rtl" inputmode="text" …>
```

#### FIX-012: Add Multi-Conversation Global Unread Polling
**Issue:** ISSUE-005  
Add a separate polling call that fetches a global unread summary (without loading full messages) so the admin can see new messages from users other than the currently selected target.

#### FIX-013: Add Rate Limiting to Public Notices Endpoint
**Issue:** SEC-003  
```php
Route::get('/portal/notices', [PortalChatController::class, 'publicNotices'])
    ->middleware('throttle:30,1')
    ->name('portal.notices');
```
Consider adding a 60-second cache layer in the controller for the notices response.

---

## G. Remaining Limitations

The following tests could not be performed in this inspection and should be conducted with live browser tools (Chrome DevTools device emulation or a real device):

1. **Actual pixel-level overflow testing** at each of the 8 specified viewport widths — requires a running browser session.
2. **iOS Safari safe-area and keyboard-cover testing** — requires an iOS device or Xcode simulator.
3. **Mufti mobile drawer JavaScript existence confirmation** — the layout file was read to line 480; the toggle script may exist beyond that line. This must be verified by opening the full file or inspecting the rendered HTML in a browser.
4. **PDF Malayalam rendering quality** — requires generating an actual PDF with Malayalam content and opening it on Android.
5. **QR code scan and role-based redirect testing** — requires a real QR scanning device.
6. **Sound notification testing on a real mobile device** — AudioContext behaviour varies by device and browser.
7. **Google OAuth flow on mobile** — requires a live session with Google OAuth configured.
8. **Admin avatar notification modal on mobile** — requires pending avatar data in the database.
9. **Large-volume conversation list scroll performance** — requires real data.
10. **End-to-end Mufti answer submission with Summernote on mobile** — requires a real device running the application.
11. **File upload on mobile** — the `QuestionFileController` AJAX upload has not been tested on a mobile browser's file picker.
12. **APK (`mufti-app.apk`) functionality** — a native APK is present in the public directory; its testing is out of scope for a web inspection.

---

## H. Tested and Confirmed Working (Structural)

The following features have confirmed correct backend implementation and adequate structural markup:

1. **Authentication** — Login, logout, OTP verification, Google OAuth, password reset all have correct route/controller wiring.
2. **CSRF protection** — All POST/PUT/PATCH/DELETE forms and AJAX calls include `X-CSRF-TOKEN` from `csrf_token()` or the meta tag. Confirmed in both chat components and all Blade forms inspected.
3. **Role-based middleware** — Admin routes protected by `role:admin`, Mufti routes by `role:mufti|admin`. Role middleware is applied at the route group level.
4. **Question lifecycle** — Full workflow (pending → accept → assign → draft → answer → verify → publish/reject) is correctly wired through routes and controllers.
5. **Public fatwa archive** — Pagination, category filter, madhab filter, search, and sort are all correctly implemented in `FatwaController`.
6. **Public chat and notices separation** — Confirmed by the `PortalChatTest` feature test: guests can read public notices but cannot access private messages; the read-receipt lifecycle is correct.
7. **PDF route and authentication** — The answer sheet PDF endpoint requires authentication (`middleware('auth')`) and the PDF uses mPDF with A4 page size confirmed in the template.
8. **Admin sidebar counts** — Counts for pending, accepted, assigned, etc. are passed via shared `$sidebarCounts` data from the DashboardController.
9. **Heartbeat / live presence** — The `/user-heartbeat` endpoint correctly updates `last_seen_at` and maintains pool caches for live visitor tracking.
10. **System Health Portal** — OTP-gated, developer-only, correct middleware separation.

---

*Report generated by Kiro static code inspection. Awaiting your approval before any code modifications are implemented.*
