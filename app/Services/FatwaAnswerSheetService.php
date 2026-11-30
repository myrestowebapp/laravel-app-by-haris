<?php

namespace App\Services;

use App\Models\FatwaActivityLog;
use App\Models\QuestionAndAnswer;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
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
     * Dynamically render the Answer Sheet in-memory (No permanent server storage).
     */
    public static function render(QuestionAndAnswer $question): string
    {
        $question->loadMissing(['category', 'madhab', 'assignedMufti', 'approver', 'user']);

        return view('admin.questions.answer-sheet-pdf', [
            'question' => $question,
        ])->render();
    }

    /**
     * Dynamically generate and serve the on-demand Answer Sheet PDF/HTML without server persistence.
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

        // Generate dynamically in-memory (Zero server disk persistence)
        $renderedHtml = self::render($question);

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '_', $question->question_id ?: ('q_' . $question->id));
        $filename = "Fatwa_Answer_Sheet_{$safeCode}.html";

        $headers = [
            'Content-Type'           => 'text/html; charset=UTF-8',
            'Cache-Control'          => 'private, no-cache, no-store, must-revalidate',
            'Pragma'                 => 'no-cache',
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

        return response($renderedHtml, 200, $headers);
    }

    /**
     * Backward-compatible alias for existing controllers (no disk persistence)
     */
    public static function generateAndPersist(QuestionAndAnswer $question, bool $force = false): string
    {
        return '';
    }

    /**
     * Backward-compatible alias
     */
    public static function exists(QuestionAndAnswer $question): bool
    {
        return true;
    }
}
