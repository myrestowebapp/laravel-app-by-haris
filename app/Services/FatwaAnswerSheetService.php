<?php

namespace App\Services;

use App\Models\FatwaActivityLog;
use App\Models\QuestionAndAnswer;
use App\Models\User;
use App\Services\Mail\EmailContentSanitizer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Language\LanguageToFont;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\Response;

class FatwaAnswerSheetService
{
    /**
     * Check whether a given user has authority to access or download the Fatwa Answer Sheet.
     */
    public static function isAuthorized(?User $user, QuestionAndAnswer $question): bool
    {
        if (!$user) {
            return false;
        }

        // 1. System Administrator
        if ($user->hasRole('admin')) {
            return true;
        }

        // 2. Any Mufti, Scholar or Faculty member with drafting or approval privilege
        if ($user->hasRole('mufti') || $user->hasRole('scholar') || $user->can_check_approve) {
            return true;
        }

        return false;
    }

    /**
     * Render the Answer Sheet Blade template into HTML for PDF generation.
     */
    public static function renderHtml(QuestionAndAnswer $question): string
    {
        $question->loadMissing(['category', 'madhab', 'assignedMufti', 'approver', 'user', 'references']);

        return view('admin.questions.answer-sheet-pdf', [
            'question'        => $question,
            'publishedAnswer' => self::publishedAnswerHtml($question),
        ])->render();
    }

    /**
     * The answer of a published fatwa as simple HTML for the PDF. Null while it is not published,
     * so a draft never gets into the sheet.
     */
    public static function publishedAnswerHtml(QuestionAndAnswer $question): ?string
    {
        if ($question->status !== 'published' || trim(strip_tags((string) $question->answer)) === '') {
            return null;
        }

        // Settings that Word leaves behind when text is pasted from it
        $raw = preg_replace(['~<!--.*?-->~s', '~<xml\b.*?</xml>~is'], '', $question->answer) ?? $question->answer;
        $html = QuestionAndAnswer::parseFatwaReferences(EmailContentSanitizer::sanitizeForWeb($raw));

        // Keep the structure, drop web-only styling and links
        $html = strip_tags($html, '<p><div><br><b><strong><i><em><u><ul><ol><li><blockquote><h1><h2><h3><h4><h5><h6><table><thead><tbody><tr><td><th>');
        $html = preg_replace('~<([a-z][a-z0-9]*)\s[^>]*>~i', '<$1>', $html) ?? $html;
        $html = self::printableText($html);

        if (!preg_match('~<(p|div|li|h[1-6]|table|blockquote)>~i', $html)) {
            $html = '<p>' . preg_replace('~(?:<br\s*/?>\s*)+~i', '</p><p>', $html) . '</p>';
        }

        // Blank paragraphs used as spacing in the web editor
        $html = preg_replace('~<p>(?:\s|&nbsp;|\x{00A0}|<br\s*/?>)*</p>~u', '', $html) ?? $html;

        // Arabic and Urdu paragraphs read from right to left, also inside a Malayalam or English answer
        return preg_replace_callback('~<(p|li|h[1-6]|blockquote)>(.*?)</\1>~is', function ($m) use ($question) {
            $class = self::scriptClass(strip_tags($m[2]), $question->language);

            if ($class === '') {
                // The Latin font has no Arabic digits
                return preg_replace('/[\x{0660}-\x{0669}\x{06F0}-\x{06F9}]+/u', '<span style="font-family: freeserif;">$0</span>', $m[0]) ?? $m[0];
            }

            return $class === 'lang-malayalam' ? $m[0] : "<{$m[1]} class=\"{$class}\">{$m[2]}</{$m[1]}>";
        }, $html) ?? $html;
    }

    /**
     * CSS class of the PDF template that has the right font and direction for a piece of text.
     */
    public static function scriptClass(?string $text, ?string $language = null): string
    {
        $text = (string) $text;

        if (preg_match('/[\x{0D00}-\x{0D7F}]/u', $text)) {
            return 'lang-malayalam';
        }
        if (!preg_match('/[\x{0600}-\x{06FF}]/u', $text) || preg_match('/[A-Za-z]/', html_entity_decode($text))) {
            return '';
        }

        return strtolower((string) $language) === 'urdu' ? 'lang-urdu' : 'lang-arabic';
    }

    /**
     * Text without the characters that no PDF font has and that would print as empty boxes:
     * emoji are left out and the open tanween forms become the ordinary ones.
     */
    public static function printableText(?string $text): string
    {
        $text = strtr((string) $text, ["\u{08F0}" => "\u{064B}", "\u{08F1}" => "\u{064C}", "\u{08F2}" => "\u{064D}"]);

        return preg_replace('/[\x{1F000}-\x{1FAFF}\x{2B00}-\x{2BFF}\x{E000}-\x{F8FF}\x{FE0F}]/u', '', $text) ?? $text;
    }

    /**
     * Backward-compatible alias for renderHtml().
     */
    public static function render(QuestionAndAnswer $question): string
    {
        return self::renderHtml($question);
    }

    /**
     * Canonical relative storage path on the 'local' disk for a question's PDF.
     */
    public static function getStoragePath(QuestionAndAnswer $question): string
    {
        return 'fatwa-answer-sheets/fatwa-answer-sheet-' . $question->id . '.pdf';
    }

    /**
     * Canonical download filename matching fatwa-answer-sheet-{id}.pdf.
     */
    public static function getDownloadFilename(QuestionAndAnswer $question): string
    {
        return 'fatwa-answer-sheet-' . $question->id . '.pdf';
    }

    /**
     * Check whether a stored file exists and contains valid PDF binary data (%PDF-).
     */
    public static function isValidStoredPdf(?string $diskPath): bool
    {
        if (!$diskPath || !Storage::disk('local')->exists($diskPath)) {
            return false;
        }

        $content = Storage::disk('local')->get($diskPath);
        return is_string($content) && strlen($content) > 100 && str_starts_with($content, '%PDF-');
    }

    /**
     * Check whether a valid stored PDF already exists for the given question.
     */
    public static function exists(QuestionAndAnswer $question): bool
    {
        $path = $question->answer_sheet_path ?: self::getStoragePath($question);
        return self::isValidStoredPdf($path);
    }

    /**
     * Generate a genuine A4 PDF binary string on the server via mPDF.
     *
     * @throws \RuntimeException if PDF generation fails or produces invalid output
     */
    public static function generatePdfBinary(QuestionAndAnswer $question): string
    {
        // mPDF's Unicode shaping and font subsetting can exceed PHP's common 128 MB default.
        // Raise the per-request limit when hosting policy permits it; leave unlimited or higher limits alone.
        $currentMemoryLimit = ini_get('memory_limit');
        if ($currentMemoryLimit !== false && $currentMemoryLimit !== '-1' && (int) $currentMemoryLimit < 256) {
            @ini_set('memory_limit', '256M');
        }

        // Shared-hosting deployments may not run Composer after uploading vendor packages.
        // Register the locked mPDF and FPDI package paths explicitly so PDF downloads do not
        // depend on Composer regenerating vendor/composer autoload metadata on the server.
        $vendorPath = base_path('vendor');
        $composerAutoloader = require $vendorPath . '/autoload.php';
        $composerAutoloader->addPsr4('Mpdf\\', $vendorPath . '/mpdf/mpdf/src');
        $composerAutoloader->addPsr4('Mpdf\\PsrHttpMessageShim\\', $vendorPath . '/mpdf/psr-http-message-shim/src');
        $composerAutoloader->addPsr4('Mpdf\\PsrLogAwareTrait\\', $vendorPath . '/mpdf/psr-log-aware-trait/src');
        $composerAutoloader->addPsr4('setasign\\Fpdi\\', $vendorPath . '/setasign/fpdi/src');
        require_once $vendorPath . '/mpdf/mpdf/src/functions.php';

        $html = self::renderHtml($question);

        $tempDir = storage_path('app/mpdf_tmp');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        if (!is_dir($tempDir) || !is_writable($tempDir)) {
            $tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'darulifta_mpdf_tmp';
            if (!is_dir($tempDir)) {
                @mkdir($tempDir, 0775, true);
            }
        }

        $defaultConfig = (new ConfigVariables())->getDefaults();
        $fontDirs = $defaultConfig['fontDir'];

        $defaultFontConfig = (new FontVariables())->getDefaults();
        $fontData = $defaultFontConfig['fontdata'];

        // FreeSerifBold.ttf lacks Malayalam Unicode glyphs (U+0D00–U+0D7F).
        // Map 'B' and 'BI' to FreeSerif.ttf so bold Malayalam & Tamil/Indic text renders without tofu boxes.
        $fontData['freeserif'] = [
            'R'          => 'FreeSerif.ttf',
            'B'          => 'FreeSerif.ttf',
            'I'          => 'FreeSerifItalic.ttf',
            'BI'         => 'FreeSerif.ttf',
            'useOTL'     => 0xFF,
            'useKashida' => 75,
        ];

        $googleSansDir = resource_path('font/Google_Sans_eng/static');
        $hasGoogleSans = is_file($googleSansDir . DIRECTORY_SEPARATOR . 'GoogleSansFlex_24pt-Regular.ttf')
            && is_file($googleSansDir . DIRECTORY_SEPARATOR . 'GoogleSansFlex_24pt-Bold.ttf');

        if ($hasGoogleSans) {
            $fontDirs[] = $googleSansDir;
            $fontData['googlesans'] = [
                'R' => 'GoogleSansFlex_24pt-Regular.ttf',
                'B' => 'GoogleSansFlex_24pt-Bold.ttf',
            ];
        }

        // Quran marks such as the small waqf letters are missing from mPDF's usual Arabic font
        // and print as empty boxes; FreeSerif has them, so such a sheet uses it for its Arabic.
        $languageToFont = new LanguageToFont();
        if (preg_match('/[\x{06D6}-\x{06ED}\x{FDF2}]/u', $html)) {
            // FreeSerif in turn lacks the one-character salawat, so that is written out
            $html = str_replace("\u{FDFA}", 'صلى الله عليه وسلم', $html);
            $languageToFont = new class extends LanguageToFont {
                public function getLanguageOptions($llcc, $adobeCJK)
                {
                    [$coreSuitable, $font] = parent::getLanguageOptions($llcc, $adobeCJK);

                    return [$coreSuitable, $font === 'xbriyaz' ? 'freeserif' : $font];
                }
            };
        }

        $mpdf = new Mpdf([
            'languageToFont'   => $languageToFont,
            'mode'             => 'utf-8',
            'format'           => 'A4',
            'orientation'      => 'P',
            'margin_left'      => 10,
            'margin_right'     => 10,
            'margin_top'       => 8,
            'margin_bottom'    => 8,
            'tempDir'          => $tempDir,
            'autoScriptToLang' => true,
            'autoLangToFont'   => true,
            'default_font'     => $hasGoogleSans ? 'googlesans' : 'dejavusans',
            'fontDir'          => $fontDirs,
            'fontdata'         => $fontData,
        ]);

        $mpdf->SetTitle('Fatwa Answer Sheet #' . ($question->question_id ?: $question->id));
        $mpdf->SetAuthor('Darul Ifta Kauzariyya');
        $mpdf->SetCreator('Darul Ifta Kauzariyya Portal');

        $mpdf->WriteHTML($html);
        $pdfBinary = $mpdf->Output('', Destination::STRING_RETURN);

        if (!is_string($pdfBinary) || strlen($pdfBinary) < 100 || !str_starts_with($pdfBinary, '%PDF-')) {
            throw new \RuntimeException('Server PDF renderer did not produce valid PDF binary output.');
        }

        return $pdfBinary;
    }

    /**
     * Generate (or reuse if up-to-date) and persist the Fatwa Answer Sheet PDF on disk.
     * Ensures stored files are genuine PDFs and updates answer_sheet_path cleanly.
     */
    public static function generateAndPersist(QuestionAndAnswer $question, bool $force = false): string
    {
        $targetPath = self::getStoragePath($question);
        $currentPath = $question->answer_sheet_path;

        // Reuse existing valid PDF if not forced and not stale relative to question updates
        if (!$force && $currentPath === $targetPath && self::isValidStoredPdf($targetPath)) {
            $storedMtime = Storage::disk('local')->lastModified($targetPath);
            $questionUpdated = $question->updated_at ? $question->updated_at->timestamp : 0;
            // A sheet made with an older version of the template is also out of date
            $templateUpdated = (int) @filemtime(resource_path('views/admin/questions/answer-sheet-pdf.blade.php'));

            $referencesUpdated = (int) strtotime((string) $question->references()->max('updated_at'));

            if (max($questionUpdated, $templateUpdated, $referencesUpdated) <= $storedMtime) {
                return $targetPath;
            }
        }

        $pdfBinary = self::generatePdfBinary($question);

        // Clean up any outdated path if it differs from canonical path
        if ($currentPath && $currentPath !== $targetPath && Storage::disk('local')->exists($currentPath)) {
            Storage::disk('local')->delete($currentPath);
        }

        Storage::disk('local')->put($targetPath, $pdfBinary);

        if ($question->answer_sheet_path !== $targetPath) {
            $question->answer_sheet_path = $targetPath;
            $question->saveQuietly();
        }

        return $targetPath;
    }

    /**
     * Serve the server-rendered A4 PDF document as a genuine application/pdf download (or inline view).
     */
    public static function serve(QuestionAndAnswer $question, bool $asDownload = true, bool $forceRegenerate = false): Response
    {
        $user = Auth::user();

        if (!self::isAuthorized($user, $question)) {
            abort(403, 'Unauthorized access to confidential Fatwa Answer Sheet.');
        }

        try {
            $storedPath = self::generateAndPersist($question, $forceRegenerate);
            $pdfBinary = Storage::disk('local')->get($storedPath);

            if (!is_string($pdfBinary) || !str_starts_with($pdfBinary, '%PDF-')) {
                // Safeguard: never serve corrupt or non-PDF content
                Storage::disk('local')->delete($storedPath);
                throw new \RuntimeException('Stored Answer Sheet is not a valid PDF document.');
            }
        } catch (\Throwable $e) {
            Log::error('Fatwa Answer Sheet PDF generation failed', [
                'question_id' => $question->id,
                'reference'   => $question->question_id,
                'error'       => $e->getMessage(),
            ]);

            abort(500, 'Unable to generate the Fatwa Answer Sheet PDF right now. Please try again.');
        }

        $filename = self::getDownloadFilename($question);
        $disposition = $asDownload ? 'attachment' : 'inline';

        // Log access audit trail
        FatwaActivityLog::log(
            $question->id,
            'answer_sheet_downloaded',
            'Answer Sheet PDF Accessed (' . ($asDownload ? 'Download' : 'View') . ')',
            'bi-file-earmark-pdf-fill',
            'info',
            'Confidential Answer Sheet PDF for #' . ($question->question_id ?: $question->id) . ' accessed by ' . ($user->name ?? 'User') . ' (Role: ' . ($user->role?->name ?? 'N/A') . ')',
            $user?->id
        );

        return response($pdfBinary, 200, [
            'Content-Type'           => 'application/pdf',
            'Content-Disposition'    => $disposition . '; filename="' . $filename . '"',
            'Content-Length'         => (string) strlen($pdfBinary),
            'Cache-Control'          => 'private, no-cache, no-store, must-revalidate',
            'Pragma'                 => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
