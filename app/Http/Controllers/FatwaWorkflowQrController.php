<?php

namespace App\Http\Controllers;

use App\Models\QuestionAndAnswer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FatwaWorkflowQrController extends Controller
{
    /**
     * Handle dynamic QR code redirection based on user role and question assignment.
     *
     * @param Request $request
     * @param string $code (question_id e.g. Q0715 or integer ID)
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function route(Request $request, string $code)
    {
        // 1. Resolve Question by question_id (e.g. Q0715) or integer id
        $question = QuestionAndAnswer::where('question_id', $code)
            ->orWhere('id', is_numeric($code) ? (int)$code : 0)
            ->first();

        if (!$question) {
            abort(404, 'Inquiry reference not found.');
        }

        // 2. Authentication Check: if guest, preserve intended URL and redirect to login
        if (!Auth::check()) {
            session(['url.intended' => $request->fullUrl()]);
            return redirect()->route('login')
                ->with('warning', 'Please sign in to access the assigned Fatwa workflow.');
        }

        $user = Auth::user();

        // 3. Role-Based Dynamic Routing
        // A. Responsible Assigned Mufti (Mufti assigned to draft answer)
        if ($user->hasRole('mufti') && (int)$question->assigned_mufti_id === (int)$user->id) {
            return redirect()->route('mufti.questions.show', $question)
                ->with('info', "Direct access via Fatwa #{$question->question_id} Answer Sheet QR Code.");
        }

        // B. Verifier Mufti (assigned verifier or faculty member with check/approve privilege)
        if ($user->hasRole('mufti') && ((int)$question->checked_approved_by === (int)$user->id || $user->can_check_approve)) {
            return redirect()->route('admin.questions.verify', $question)
                ->with('info', "Verification portal accessed via Fatwa #{$question->question_id} QR Code.");
        }

        // C. System Administrator
        if ($user->hasRole('admin')) {
            return redirect()->route('admin.questions.show', $question)
                ->with('info', "Inquiry dossier accessed via Fatwa #{$question->question_id} QR Code.");
        }

        // D. Unauthorized Access: Strict Privacy Protection (No details leaked)
        return response()->view('errors.qr-unauthorized', [
            'referenceCode' => $question->question_id ?? $code,
        ], 403);
    }
}
