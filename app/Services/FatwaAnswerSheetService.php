<?php

namespace App\Services;

use App\Models\FatwaActivityLog;
use App\Models\QuestionAndAnswer;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class FatwaAnswerSheetService
{
    /**
     * Storage disk for confidential internal fatwa documents (non-public).
     */
    public const DISK = 'local';

    /**
     * Directory under storage/app.
     */
    public const DIRECTORY = 'fatwa_answer_sheets';

    /**
     * Get the relative storage path for a given question's answer sheet.
     */
    public static function getStoragePath(QuestionAndAnswer $question): string
    {
        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '_', $question->question_id ?: ('q_' . $question->id));
        return self::DIRECTORY . "/answer_sheet_{$safeCode}.html";
    }

    /**
     * Check if a persisted answer sheet document already exists.
     */
    public static function exists(QuestionAndAnswer $question): bool
    {
        $path = $question->answer_sheet_path ?: self::getStoragePath($question);
        return Storage::disk(self::DISK)->exists($path);
    }

    /**
     * Generate and persist the Answer Sheet document if not already existing.
     *
     * @param QuestionAndAnswer $question
     * @param bool $force Force regeneration if already existing
     * @return string Relative storage path
     */
    public static function generateAndPersist(QuestionAndAnswer $question, bool $force = false): string
    {
        $path = self::getStoragePath($question);

        if (!$force && Storage::disk(self::DISK)->exists($path)) {
            if ($question->answer_sheet_path !== $path) {
                $question->update(['answer_sheet_path' => $path]);
            }
            return $path;
        }

        $question->loadMissing(['category', 'madhab', 'assignedMufti', 'approver']);

        // Render high-fidelity print template with SVG QR code & Google Noto Fonts
        $renderedHtml = view('admin.questions.answer-sheet-pdf', [
            'question' => $question,
        ])->render();

        Storage::disk(self::DISK)->put($path, $renderedHtml);

        $question->update([
            'answer_sheet_path' => $path,
        ]);

        return $path;
    }

    /**
     * Verify whether a given user has authority to access or download the Fatwa Answer Sheet.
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

        // 2. Assigned Answering Mufti
        if ($user->hasRole('mufti') && (int)$question->assigned_mufti_id === (int)$user->id) {
            return true;
        }

        // 3. Assigned Verifier Mufti or Faculty with approval privilege
        if ($user->hasRole('mufti') && ((int)$question->checked_approved_by === (int)$user->id || $user->can_check_approve)) {
            return true;
        }

        return false;
    }

    /**
     * Serve the persisted PDF Answer Sheet to the authorized user.
     *
     * @param QuestionAndAnswer $question
     * @param bool $asDownload Whether to force download as an attachment
     * @return Response
     */
    public static function serve(QuestionAndAnswer $question, bool $asDownload = false): Response
    {
        $user = Auth::user();

        if (!self::isAuthorized($user, $question)) {
            abort(403, 'Unauthorized access to confidential Fatwa Answer Sheet.');
        }

        // Retrieve existing document or generate & persist if first time
        $path = self::generateAndPersist($question);
        $content = Storage::disk(self::DISK)->get($path);

        $filename = "Fatwa_Answer_Sheet_{$question->question_id}.html";
        $headers = [
            'Content-Type'        => 'text/html; charset=UTF-8',
            'Cache-Control'       => 'private, no-cache, no-store, must-revalidate',
            'Pragma'              => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($asDownload) {
            $headers['Content-Disposition'] = 'attachment; filename="' . $filename . '"';
        } else {
            $headers['Content-Disposition'] = 'inline; filename="' . $filename . '"';
        }

        // Log access audit trail
        FatwaActivityLog::log(
            $question->id,
            'answer_sheet_downloaded',
            'Answer Sheet PDF Accessed (' . ($asDownload ? 'Download' : 'View') . ')',
            'bi-file-earmark-pdf-fill',
            'info',
            'Confidential Answer Sheet for #' . $question->question_id . ' accessed by ' . ($user->name ?? 'User') . ' (Role: ' . ($user->role?->name ?? 'N/A') . ')',
            $user?->id
        );

        return response($content, 200, $headers);
    }
}
