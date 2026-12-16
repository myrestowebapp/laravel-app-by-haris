<?php

namespace App\Http\Controllers\Api\Mufti;

use App\Http\Controllers\Controller;
use App\Models\QuestionAndAnswer;
use App\Models\FatwaActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MuftiQuestionApiController extends Controller
{
    /**
     * A scholar may read questions assigned to them and those they verified or published
     * (the same set the question list shows). Admins may read all.
     */
    private function findReadable($id, User $user): QuestionAndAnswer
    {
        $question = QuestionAndAnswer::findOrFail($id);

        $allowed = $user->hasRole('admin')
            || in_array($user->id, [
                (int) $question->assigned_mufti_id,
                (int) $question->checked_approved_by,
                (int) $question->published_by,
            ], true)
            || $question->statusHistory()->where('user_id', $user->id)->where('new_status', 'approved')->exists();

        abort_unless($allowed, 403, 'This question is not assigned to you.');

        return $question;
    }

    /**
     * Only the assigned scholar (or an admin) may write, and never over a published or rejected
     * question: the app's save would silently take a published fatwa offline.
     */
    private function findWritable($id, User $user): QuestionAndAnswer
    {
        $question = QuestionAndAnswer::findOrFail($id);

        abort_unless(
            (int) $question->assigned_mufti_id === (int) $user->id || $user->hasRole('admin'),
            403,
            'This question is not assigned to you.'
        );
        abort_if(
            in_array($question->status, ['published', 'rejected'], true),
            409,
            'This question is already ' . $question->status . ' and cannot be changed from the app.'
        );

        return $question;
    }

    /**
     * Check for live incoming assignments (for mobile app call alerts)
     */
    public function checkIncomingCalls(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated'], 401);
        }

        $openedQuestionIds = FatwaActivityLog::where('user_id', $user->id)
            ->where('event', 'mufti_opened')
            ->whereNotNull('question_id')
            ->pluck('question_id')
            ->toArray();

        $unopenedAssignedQuery = QuestionAndAnswer::with(['category', 'madhab', 'user'])
            ->where('assigned_mufti_id', $user->id)
            ->where('status', 'assigned');

        if (!empty($openedQuestionIds)) {
            $unopenedAssignedQuery->whereNotIn('id', $openedQuestionIds);
        }

        $unopenedAssigned = $unopenedAssignedQuery->latest('updated_at')->get();
        $count = $unopenedAssigned->count();

        if ($count === 0) {
            return response()->json([
                'status'            => 'success',
                'has_incoming_call' => false,
                'assigned_count'    => 0,
                'data'              => null,
            ]);
        }

        if ($count === 1) {
            $single = $unopenedAssigned->first();
            return response()->json([
                'status'            => 'success',
                'has_incoming_call' => true,
                'assigned_count'    => 1,
                'forward_target'    => 'task_details',
                'target_url'        => '/tasks/' . $single->id,
                'data'              => [
                    'id'             => $single->id,
                    'ticket_no'      => $single->question_id ?? ("#" . $single->id),
                    'title'          => $single->title ?: 'New Question for Ruling',
                    'question'       => $single->safe_body ?: 'Question assigned for scholarly review and fatwa.',
                    'category'       => $single->category?->name ?? 'General Fiqh',
                    'madhab'         => $single->madhab?->name ?? 'Hanafi',
                    'asker_name'     => $single->user?->name ?? 'Darul Ifta Questioner',
                    'urgency'        => 'HIGH PRIORITY',
                    'assigned_count' => 1,
                    'forward_target' => 'task_details',
                    'target_url'     => '/tasks/' . $single->id,
                    'assigned_at'    => $single->updated_at ? $single->updated_at->toIso8601String() : now()->toIso8601String(),
                ]
            ]);
        }

        $firstItem = $unopenedAssigned->first();
        return response()->json([
            'status'            => 'success',
            'has_incoming_call' => true,
            'assigned_count'    => $count,
            'forward_target'    => 'dashboard',
            'target_url'        => '/',
            'data'              => [
                'id'             => $firstItem->id,
                'ticket_no'      => "{$count} NEW FATWAS",
                'title'          => "{$count} New Questions Assigned for Your Ruling",
                'question'       => "You have {$count} unreviewed scholarly inquiries waiting in your workspace.",
                'category'       => 'Multiple Inquiries',
                'madhab'         => 'Darul Ifta Council',
                'asker_name'     => 'Darul Ifta Academic Desk',
                'urgency'        => 'URGENT DISPATCH',
                'assigned_count' => $count,
                'forward_target' => 'dashboard',
                'target_url'     => '/',
                'assigned_at'    => $firstItem->updated_at ? $firstItem->updated_at->toIso8601String() : now()->toIso8601String(),
            ]
        ]);
    }

    /**
     * Mark Question as Opened
     */
    public function markOpened(Request $request, $id)
    {
        $user = Auth::user();
        $question = $this->findReadable($id, $user);

        if ($user) {
            FatwaActivityLog::log(
                $question->id,
                'mufti_opened',
                'Mufti ' . $user->name . ' Opened the Fatwa',
                'bi-eye-fill',
                'info',
                'Mufti ' . $user->name . ' opened the fatwa @ ' . now()->format('Y-m-d H:i:s'),
                $user->id
            );
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Fatwa marked as opened.',
        ]);
    }

    /**
     * Tabbed Scholarly Inquiry Repository
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $tab = $request->get('tab', 'assigned');
        $search = $request->get('search', '');
        $madhabId = $request->get('madhab_id');
        $categoryId = $request->get('category_id');

        $countsData = QuestionAndAnswer::where('assigned_mufti_id', $user->id)
            ->selectRaw('status, count(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->toArray();

        $publishedCount = $countsData['published'] ?? 0;
        $totalEver = array_sum($countsData);
        $assignedActiveCount = $totalEver - $publishedCount;

        $counts = [
            'assigned' => $assignedActiveCount,
            'pending'  => $assignedActiveCount,
            'verified' => QuestionAndAnswer::where(function ($q) use ($user) {
                $q->where('checked_approved_by', $user->id)
                  ->orWhereHas('statusHistory', fn($h) => $h->where('user_id', $user->id)->where('new_status', 'approved'));
            })->count(),
            'approved' => QuestionAndAnswer::where(function ($q) use ($user) {
                $q->where('published_by', $user->id)
                  ->orWhere('checked_approved_by', $user->id);
            })->whereIn('status', ['approved', 'published'])->count(),
        ];

        $query = QuestionAndAnswer::with(['user', 'category', 'madhab', 'references', 'statusHistory']);

        if ($tab === 'verified') {
            $query->where(function ($q) use ($user) {
                $q->where('checked_approved_by', $user->id)
                  ->orWhereHas('statusHistory', fn($h) => $h->where('user_id', $user->id)->where('new_status', 'approved'));
            });
        } elseif ($tab === 'approved') {
            $query->where(function ($q) use ($user) {
                $q->where('published_by', $user->id)
                  ->orWhere('checked_approved_by', $user->id);
            })->whereIn('status', ['approved', 'published']);
        } else {
            // Default: All active non-published inquiries assigned to this scholar
            $query->where('assigned_mufti_id', $user->id)
                  ->where('status', '!=', 'published')
                  ->orderByRaw("CASE 
                      WHEN status = 'assigned' AND (draft_answer IS NULL OR draft_answer = '') THEN 1 
                      WHEN status = 'assigned' AND (draft_answer IS NOT NULL AND draft_answer != '') THEN 2 
                      WHEN status = 'answered' THEN 3 
                      ELSE 4 END ASC");
        }

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('question_id', 'like', "%{$search}%")
                  ->orWhere('title', 'like', "%{$search}%")
                  ->orWhere('body', 'like', "%{$search}%");
            });
        }

        if (!empty($madhabId)) {
            $query->where('madhab_id', $madhabId);
        }
        if (!empty($categoryId)) {
            $query->where('category_id', $categoryId);
        }

        $questions = $query->latest('updated_at')->paginate(20);
        // The app renders the body as HTML
        $questions->getCollection()->each(fn ($q) => $q->setAttribute('body', $q->safe_body));

        return response()->json([
            'status' => 'success',
            'tab'    => $tab,
            'counts' => $counts,
            'data'   => $questions,
        ]);
    }

    /**
     * Show Specific Inquiry
     */
    public function show($id)
    {
        $user = Auth::user();
        $question = $this->findReadable($id, $user);
        $question->load(['user', 'category', 'madhab', 'references', 'draftReferences', 'statusHistory']);

        if ((int) $question->assigned_mufti_id === (int) $user->id) {
            FatwaActivityLog::log(
                $question->id,
                'mufti_opened',
                'Mufti ' . $user->name . ' Opened the Fatwa',
                'bi-eye-fill',
                'info',
                'Mufti ' . $user->name . ' opened the fatwa @ ' . now()->format('Y-m-d H:i:s'),
                $user->id
            );
        }

        $question->setAttribute('body', $question->safe_body); // rendered as HTML by the app

        return response()->json([
            'status' => 'success',
            'data'   => $question,
        ]);
    }

    /**
     * Submit Fatwa Ruling
     */
    public function submitAnswer(Request $request, $id)
    {
        $user = Auth::user();
        $question = $this->findWritable($id, $user);

        $request->validate([
            'summary'     => 'required|string|min:5',
            'full_answer' => 'required|string|min:15',
            'references'  => 'nullable|array',
        ]);

        $question->update([
            'title'        => $request->summary,
            'draft_answer' => $request->full_answer,
            'status'       => 'answered',
        ]);

        if ($request->has('references') && is_array($request->references)) {
            if (method_exists($question, 'draftReferences')) {
                $question->draftReferences()->delete();
                foreach ($request->references as $index => $ref) {
                    if (!empty($ref['arabic_text'])) {
                        $question->draftReferences()->create([
                            'arabic_text' => $ref['arabic_text'],
                            'book_name'   => $ref['book_name'] ?? '',
                            'language'    => $ref['language'] ?? 'Arabic',
                            'sort_order'  => $index,
                            'is_draft'    => true,
                        ]);
                    }
                }
            }
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Scholarly ruling submitted successfully for institutional verification.',
            'data'    => $question->fresh(['draftReferences', 'references']),
        ]);
    }

    /**
     * Save Draft In-Progress
     */
    public function saveDraft(Request $request, $id)
    {
        $question = $this->findWritable($id, Auth::user());

        $question->update([
            'title'        => $request->input('summary', $question->title),
            'draft_answer' => $request->input('full_answer', $question->draft_answer),
        ]);

        if ($request->has('references') && is_array($request->references) && method_exists($question, 'draftReferences')) {
            $question->draftReferences()->delete();
            foreach ($request->references as $index => $ref) {
                if (!empty($ref['arabic_text'])) {
                    $question->draftReferences()->create([
                        'arabic_text' => $ref['arabic_text'],
                        'book_name'   => $ref['book_name'] ?? '',
                        'language'    => $ref['language'] ?? 'Arabic',
                        'sort_order'  => $index,
                        'is_draft'    => true,
                    ]);
                }
            }
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Draft saved successfully.',
        ]);
    }
}
