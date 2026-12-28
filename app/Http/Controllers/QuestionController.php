<?php

namespace App\Http\Controllers;

use App\Models\DocumentReadTracker;
use App\Models\TrainingModule;
use App\Models\TrainingSessions;
use App\Models\ExamResult;
use \App\Models\MasterQuestion;
use Auth;
use Illuminate\Http\Request;
use DB;
use App\Services\AnnualTrainingDocumentProgress;
class QuestionController extends Controller
{
    public function index($moduleId)
    {
        $module = TrainingModule::with('questions')->findOrFail($moduleId);
        return view('questions.manage', compact('module'));
    }

    /**
     * Bulk Store/Update questions
     */
    public function sync(Request $request, $moduleId)
    {
        $request->validate([
            'questions' => 'required|array|min:1',
            'questions.*.question_text' => 'required|string',
            'questions.*.correct_answer' => 'required|in:Yes,No',
        ]);

        $module = TrainingModule::findOrFail($moduleId);

        DB::transaction(function () use ($request, $module) {
            // Remove old questions to sync fresh
            $module->questions()->delete();

            foreach ($request->questions as $qData) {
                $module->questions()->create([
                    'question_text' => $qData['question_text'],
                    'correct_answer' => $qData['correct_answer'],
                ]);
            }
        });

        return redirect()->route('trainings.index')
            ->with('success', 'Question paper updated for ' . $module->name);
    }

    public function showReadingRoom($moduleId)
    {
        $module = TrainingModule::with(['examDocuments', 'documents'])->findOrFail($moduleId);
        abort_if($module->isAdditionalTraining(), 404);

        if ($module->isExpired()) {
            return redirect()->route('exam.list')
                ->with('error', 'This assessment has already ended.');
        }

        if (!$module->documents()->exists()) {
            return redirect()->route('exams.take', $module->id);
        }

        if ($module->examDocuments->isEmpty()) {
            return redirect()->route('exam.list')
                ->with('error', 'No reviewed documents are enabled for this assessment yet.');
        }

        if ($module->training_type === 'classroom' && !$this->hasClassroomAttendance($module)) {
            return redirect()->route('exam.list')
                ->with('error', 'Your attendance for this classroom training has not been marked by the trainer yet. You cannot access the documents until then.');
        }

        $annualProgress = null;
        $annualNextUnlockAt = null;
        $annualLatestViews = collect();
        $readingDocuments = $module->examDocuments;
        if (app(AnnualTrainingDocumentProgress::class)->isAnnual($module)) {
            abort_unless($module->trainees()->where('users.id', auth()->id())->exists(), 403);
            $progressService = app(AnnualTrainingDocumentProgress::class);
            $progressService->unlockEligibleBatch($module, auth()->id());
            $annualProgress = DB::table('annual_training_document_progress')
                ->where('user_id', auth()->id())->where('exam_id', $module->id)
                ->get()->keyBy('document_id');
            $annualLatestViews = DB::table('annual_training_document_logs')
                ->where('user_id', auth()->id())->where('exam_id', $module->id)
                ->where('action', 'opened')->orderByDesc('viewed_at')->get()
                ->unique('document_id')->keyBy('document_id');
            $readingDocuments = $module->documents->whereNotNull('reviewed_at')->values();
            $currentBatch = (int) $annualProgress->max('unlock_day');
            $batchRows = $annualProgress->where('unlock_day', $currentBatch);
            if ($batchRows->isNotEmpty() && $batchRows->every(fn($row) => $row->status === 'completed')) {
                $latest = $batchRows->max('completed_at');
                $annualNextUnlockAt = $latest ? \Illuminate\Support\Carbon::parse($latest)->addDay()->startOfDay() : null;
            }
        }

        $tracker = null;
        $remainingSeconds = 0;
        if ($annualProgress === null) {
            $requiredSeconds = $module->examRequiredReadingSeconds();
            $tracker = DocumentReadTracker::firstOrCreate(
                ['user_id' => auth()->id(), 'training_module_id' => $module->id],
                ['required_seconds' => $requiredSeconds, 'started_at' => now()]
            );
            $tracker->required_seconds = max((int) $tracker->required_seconds, $requiredSeconds);
            if (!$tracker->completed_at) {
                $tracker->started_at = now();
                $tracker->completed_at = null;
            }
            $tracker->save();
            $elapsedSeconds = $tracker->started_at ? $tracker->started_at->diffInSeconds(now()) : 0;
            $remainingSeconds = max(0, (int) $tracker->required_seconds - $elapsedSeconds);
        }

        return view('exams.read_documents', compact('module', 'tracker', 'remainingSeconds', 'annualProgress', 'annualNextUnlockAt', 'readingDocuments', 'annualLatestViews'));
    }

    public function completeAnnualDocument($moduleId, $documentId)
    {
        $module = TrainingModule::with(['examDocuments', 'documents'])->findOrFail($moduleId);
        abort_if($module->isAdditionalTraining(), 404);
        abort_unless(app(AnnualTrainingDocumentProgress::class)->isAnnual($module), 404);
        abort_unless($module->trainees()->where('users.id', auth()->id())->exists(), 403);

        $document = $module->documents->firstWhere('id', (int) $documentId);
        abort_unless($document, 404);

        app(AnnualTrainingDocumentProgress::class)->unlockEligibleBatch($module, auth()->id());
        $progress = DB::table('annual_training_document_progress')->where('user_id', auth()->id())
            ->where('exam_id', $module->id)->where('document_id', $documentId)->first();
        abort_unless($progress && $progress->status !== 'locked', 403, 'This document is locked.');

        $wasOpened = DB::table('annual_training_document_logs')->where('user_id', auth()->id())
            ->where('exam_id', $module->id)->where('document_id', $documentId)
            ->where('action', 'opened')->exists();
        abort_unless($wasOpened, 403, 'Open the document before marking it as read.');

        if ($progress->status !== 'completed') {
            DB::transaction(function () use ($module, $documentId, $progress) {
                DB::table('annual_training_document_progress')->where('id', $progress->id)->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('annual_training_document_logs')->insert([
                    'user_id' => auth()->id(),
                    'exam_id' => $module->id,
                    'document_id' => $documentId,
                    'action' => 'completed',
                    'viewed_at' => now(),
                    'created_at' => now(),
                ]);
            });
        }

        if (app(AnnualTrainingDocumentProgress::class)->allCompleted($module, auth()->id())) {
            DocumentReadTracker::updateOrCreate(
                ['user_id' => auth()->id(), 'training_module_id' => $module->id],
                ['required_seconds' => $module->examRequiredReadingSeconds(), 'started_at' => now(), 'completed_at' => now()]
            );
            return redirect()->route('exams.read', $module->id)->with('success', 'All annual training documents are complete. The final examination is unlocked.');
        }

        return redirect()->route('exams.read', $module->id)->with('success', 'Document marked as completed.');
    }

    public function completeReading(Request $request, $moduleId)
    {
        $module = TrainingModule::with('examDocuments')->findOrFail($moduleId);
        abort_if($module->isAdditionalTraining(), 404);

        if ($module->isExpired()) {
            return redirect()->route('exam.list')
                ->with('error', 'This assessment has already ended.');
        }

        if (app(AnnualTrainingDocumentProgress::class)->isAnnual($module)) {
            abort_unless($module->trainees()->where('users.id', auth()->id())->exists(), 403);
            if (!app(AnnualTrainingDocumentProgress::class)->allCompleted($module, auth()->id())) {
                return redirect()->route('exams.read', $module->id)
                    ->with('error', 'Complete every assigned document before accessing the final examination.');
            }
        }

        if (!$module->documents()->exists()) {
            return redirect()->route('exams.take', $module->id);
        }

        if ($module->examDocuments->isEmpty()) {
            return redirect()->route('exam.list')
                ->with('error', 'No reviewed documents are enabled for this assessment yet.');
        }

        $tracker = DocumentReadTracker::where('user_id', auth()->id())
            ->where('training_module_id', $module->id)
            ->firstOrFail();

        $requiredSeconds = max($module->examRequiredReadingSeconds(), (int) $tracker->required_seconds);
        $elapsedSeconds = $tracker->started_at ? $tracker->started_at->diffInSeconds(now()) : 0;

        $skipReadingTime = $request->boolean('skip_reading_time')
            && $module->training_type === 'classroom';

        if ($elapsedSeconds < $requiredSeconds && !$skipReadingTime) {
            return back()->with('error', 'Please complete the required reading time before starting the assessment.');
        }

        $tracker->update([
            'required_seconds' => $requiredSeconds,
            'completed_at' => now(),
        ]);

        if ($module->training_type === 'self_training') {
            $module->trainees()->updateExistingPivot(auth()->id(), [
                'attendance_status' => 'present',
                'attendance_marked_at' => now(),
                'attendance_marked_by' => auth()->id(),
            ]);
        }

        return redirect()->route('exam.list')->with('success', 'Reading completed. Assessment is now enabled.');
    }

    public function takeExam($moduleId)
    {
        $module = TrainingModule::with('examDocuments')->findOrFail($moduleId);
        abort_if($module->isAdditionalTraining(), 404);

        if ($module->isExpired()) {
            return redirect()->route('exam.list')
                ->with('error', 'This assessment has already ended.');
        }

        $assignment = $module->currentAssignmentForUser(auth()->id());
        $latestResult = $assignment?->assessment_id
            ? ExamResult::where('user_id', auth()->id())->where('training_module_id', $module->id)->where('assessment_id', $assignment->assessment_id)->latest('created_at')->first()
            : null;

        if (app(AnnualTrainingDocumentProgress::class)->isAnnual($module)) {
            abort_unless($module->trainees()->where('users.id', auth()->id())->exists(), 403);
            if (!app(AnnualTrainingDocumentProgress::class)->allCompleted($module, auth()->id())) {
                return redirect()->route('exams.read', $module->id)
                    ->with('error', 'Complete all assigned annual training documents before taking the examination.');
            }
        }

        $currentAttemptCount = $assignment && $assignment->assessment_id
            ? app(\App\Services\AssessmentAttemptService::class)->attemptCount($assignment->assessment_id)
            : 0;
        if ($assignment && (($latestResult && $latestResult->is_passed) || $currentAttemptCount >= 3)) {
            return redirect()->route('exam.list')
                ->with('error', 'No assessment attempts remain for this assignment.');
        }

        $tracker = DocumentReadTracker::where('user_id', auth()->id())
            ->where('training_module_id', $module->id)
            ->first();

        if ($module->documents()->exists() && (!$tracker || !$tracker->completed_at)) {
            return redirect()->route('exams.read', $module->id)
                ->with('error', 'Please complete the required document reading before starting the assessment.');
        }

        if (!$module->documents()->exists() && $module->training_type === 'classroom' && !$this->hasClassroomAttendance($module)) {
            return redirect()->route('exam.list')
                ->with('error', 'Your attendance for this classroom training has not been marked by the trainer yet.');
        }

        $examPaper = collect();

        foreach ($module->examDocuments as $doc) {
            $quota = (int) ($doc->pivot->question_quota ?? 0);
            if ($quota <= 0) {
                continue;
            }

            // Pick random questions from the Master Pool of this document
            $randomQuestions = MasterQuestion::where('master_document_id', $doc->id)
                ->inRandomOrder()
                ->limit($quota)
                
                ->get();

            $examPaper = $examPaper->concat($randomQuestions);
        }

        // Shuffle final list so questions from different SOPs are mixed
        $examPaper = $examPaper->shuffle();

        session([
            $this->examPaperSessionKey($module->id) => $examPaper->pluck('id')->values()->all(),
        ]);


        return view('exams.take', compact('module', 'examPaper'));
    }



    public function submitExam(Request $request, $moduleId)
    {
        // A reviewed assessment may intentionally contain no questions.
        $request->validate([
            'answers' => 'nullable|array',
        ]);


        $module = TrainingModule::with('examDocuments')->findOrFail($moduleId);
        abort_if($module->isAdditionalTraining(), 404);

        if (app(AnnualTrainingDocumentProgress::class)->isAnnual($module)) {
            abort_unless($module->trainees()->where('users.id', auth()->id())->exists(), 403);
        }

        if ($module->isExpired()) {
            return redirect()->route('exam.list')
                ->with('error', 'This assessment has already ended.');
        }

        $tracker = DocumentReadTracker::where('user_id', auth()->id())
            ->where('training_module_id', $module->id)
            ->first();

        if ($module->documents()->exists() && (!$tracker || !$tracker->completed_at)) {
            return redirect()->route('exams.read', $module->id)
                ->with('error', 'Please complete the required document reading before submitting the assessment.');
        }

        if (
            app(AnnualTrainingDocumentProgress::class)->isAnnual($module)
            && !app(AnnualTrainingDocumentProgress::class)->allCompleted($module, auth()->id())
        ) {
            return redirect()->route('exams.read', $module->id)->with('error', 'Complete all assigned annual training documents before submitting the examination.');
        }

        if (!$module->documents()->exists() && $module->training_type === 'classroom' && !$this->hasClassroomAttendance($module)) {
            return redirect()->route('exam.list')
                ->with('error', 'Your attendance for this classroom training has not been marked by the trainer yet.');
        }

        $storedQuestionIds = session()->pull($this->examPaperSessionKey($module->id), []);
        $storedQuestionIds = array_values(array_filter(array_map('intval', (array) $storedQuestionIds)));

        $userAnswers = $request->input('answers', []); // Format: [question_id => "Yes/No"]
        $questionIds = !empty($storedQuestionIds) ? $storedQuestionIds : array_map('intval', array_keys($userAnswers));

        // 2. Fetch only the questions that were in the user's exam paper
        // This ensures we grade against the correct pool
        $questions = MasterQuestion::whereIn('id', $questionIds)->get();

        $totalQuestions = !empty($storedQuestionIds) ? count($storedQuestionIds) : $questions->count();

        $correctCount = 0;
        $details = []; // Optional: To store which specific ones they got wrong

        // 3. Compare User Answer vs Master Answer
        foreach ($questions as $question) {
            $submittedAnswer = $userAnswers[$question->id] ?? null;
            $isCorrect = ($submittedAnswer === $question->correct_answer);

            if ($isCorrect) {
                $correctCount++;
            }

            // Store details for an "Audit Trail" or Review Page
            $details[] = [
                'question_text' => $question->question_text,
                'user_answer' => $submittedAnswer,
                'actual_answer' => $question->correct_answer,
                'is_correct' => $isCorrect
            ];
        }

        // 4. Calculate Percentage
        $percentage = ($totalQuestions > 0) ? ($correctCount / $totalQuestions) * 100 : 100;

        // Each training sets its own passing threshold.
        $passMark = (float) $module->passing_percentage;
        $isPassed = $percentage >= $passMark;

        // Serialize submissions on the assignment row so simultaneous requests cannot exceed three attempts.
        $result = DB::transaction(function () use ($module, $isPassed, $totalQuestions, $correctCount, $percentage, $details) {
            $assignment = DB::table('training_user')
                ->where('training_module_id', $module->id)
                ->where('user_id', auth()->id())
                ->lockForUpdate()
                ->first();

            if (!$assignment)
                abort(403);
            if (!$assignment->assessment_id) {
                $assessmentId = app(\App\Services\AssessmentAttemptService::class)->newAssessmentId();
                DB::table('training_user')->where('id', $assignment->id)->update(['assessment_id' => $assessmentId]);
                $assignment->assessment_id = $assessmentId;
            }
            $attempts = app(\App\Services\AssessmentAttemptService::class)->attemptCount($assignment->assessment_id);
            if ($attempts >= 3 || DB::table('exam_results')->where('assessment_id', $assignment->assessment_id)->where('is_passed', true)->exists()) {
                abort(403, 'No assessment attempts remain for this assignment.');
            }

            $result = ExamResult::create([
                'user_id' => auth()->id(),
                'training_module_id' => $module->id,
                'assessment_id' => $assignment->assessment_id,
                'total_questions_attempted' => $totalQuestions,
                'correct_answers' => $correctCount,
                'percentage' => $percentage,
                'is_passed' => $isPassed,
                'details' => $details,
            ]);

            if (!$isPassed && $attempts === 2) {
                $guard = config('auth.defaults.guard', 'web');
                $coordinatorRoleIds = \Spatie\Permission\Models\Role::query()
                    ->where('guard_name', $guard)
                    ->get(['id', 'name'])
                    ->filter(function ($role) {
                        $normalizedName = preg_replace('/[^a-z0-9]/', '', strtolower($role->name));

                        return in_array($normalizedName, [
                            'admin',
                            'superadmin',
                            'coordinator',
                            'cooridator',
                            'trainingcoordinator',
                            'trainingcooridator',
                        ], true);
                    })
                    ->pluck('id');

                $coordinators = $coordinatorRoleIds->isEmpty()
                    ? collect()
                    : \App\Models\User::whereHas('roles', function ($query) use ($coordinatorRoleIds) {
                        $query->whereIn('roles.id', $coordinatorRoleIds);
                    })->get();

                foreach ($coordinators as $coordinator) {
                    \App\Models\Notification::create([
                        'user_id' => $coordinator->id,
                        'title' => 'Training Assessment Failed',
                        'message' => auth()->user()->name . ' failed all three attempts for ' . $module->name . '.',
                        'type' => 'training_assessment_failed',
                        'training_id' => $module->id,
                    ]);
                }
            }

            return $result;
        });

        if ($module->trainees()->where('users.id', auth()->id())->exists()) {
            $module->syncTrainingStatusForUser(auth()->user());
        }

        // 6. Log a Training Card entry for self-training passes (no trainer to log attendance for them)
        if ($module->training_type === 'self_training' && $isPassed) {
            $trainerId = optional($module->trainers()->first())->id ?? $module->created_by ?? auth()->id();

            TrainingSessions::updateOrCreate(
                [
                    'trainee_id' => auth()->id(),
                    'topic' => $module->name,
                ],
                [
                    'training_date' => now()->toDateString(),
                    'trainer_id' => $trainerId,
                    'topic' => $module->name,
                    'register_no' => 'N/A',
                    'page_no' => 'N/A',
                    'session_brief_type' => 'Self Training',
                    'session_comments' => 'Auto-logged on self-training exam pass.',
                    'is_approved' => true,
                    'approved_by' => $trainerId,
                    'approved_at' => now(),
                ]
            );
        }

        // 7. Redirect to the result view
        return redirect()->route('exams.result', $result->id)
            ->with(
                $isPassed ? 'success' : 'error',
                $isPassed
                    ? 'Congratulations! You passed the assessment.'
                    : 'You did not pass this attempt. Your score was ' . round($percentage)
                        . '%; the passing score is ' . round($passMark) . '%. Please review the training material before retrying.'
            );
    }

    private function hasClassroomAttendance(TrainingModule $module): bool
    {
        $trainee = $module->trainees()->where('users.id', auth()->id())->first();

        return $trainee && $trainee->pivot->attendance_status === 'present';
    }

    private function examPaperSessionKey(int $moduleId): string
    {
        return 'exam_paper.' . auth()->id() . '.' . $moduleId;
    }


    public function showResult($resultId)
    {
        // Load the result along with the module name to display to the user
        $result = \App\Models\ExamResult::with(['user', 'module'])->findOrFail($resultId);
        abort_if($result->module?->isAdditionalTraining(), 404);

        if (!$this->canViewExamResult($result)) {
            abort(403, 'Unauthorized action.');
        }

        return view('exams.result', compact('result'));
    }

    public function userHistory()
    {
        // Using paginate(10) instead of get() for better performance as history grows
        $results = \App\Models\ExamResult::where('user_id', auth()->id())
            ->whereHas('module', fn ($query) => $query->where('is_additional', false))
            ->whereHas('module', fn ($query) => $query->whereDoesntHave('parent', fn ($parent) => $parent->where('is_additional', true)))
            ->with('module')
            ->latest() // Shortcut for orderBy('created_at', 'desc')
            ->paginate(10);

        return view('exams.history', compact('results'));
    }

    public function adminLogs()
    {
        if (!$this->canViewAllExamResults()) {
            abort(403, 'Unauthorized action.');
        }

        // Fetch stats for the top cards
        $stats = [
            'total' => \App\Models\ExamResult::count(),
            'passed' => \App\Models\ExamResult::where('is_passed', true)->count(),
            'failed' => \App\Models\ExamResult::where('is_passed', false)->count(),
        ];

        $logs = \App\Models\ExamResult::with(['user', 'module'])
            ->latest()
            ->paginate(15);

        return view('admin.exams.logs', compact('logs', 'stats'));
    }

    public function showExamDetails($resultId)
    {
        // Fetch the result with related user and module
        $result = \App\Models\ExamResult::with(['user', 'module'])->findOrFail($resultId);
        abort_if($result->module?->isAdditionalTraining(), 404);

        if (!$this->canViewExamResult($result)) {
            abort(403, 'Unauthorized action.');
        }

        $details = is_array($result->details)
            ? $result->details
            : (json_decode($result->details, true) ?? []);

        $canViewAllExamResults = $this->canViewAllExamResults();

        return view('admin.exams.details', compact('result', 'details', 'canViewAllExamResults'));
    }

    private function canViewExamResult(\App\Models\ExamResult $result): bool
    {
        return $result->user_id === auth()->id() || $this->canViewAllExamResults();
    }

    private function canViewAllExamResults(): bool
    {
        $user = auth()->user();

        if (!$user) {
            return false;
        }

        try {
            if (method_exists($user, 'getRoleNames')) {
                $adminRoles = ['admin', 'super admin', 'super-admin'];
                $hasAdminRole = $user->getRoleNames()
                    ->map(fn($role) => strtolower($role))
                    ->intersect($adminRoles)
                    ->isNotEmpty();

                if ($hasAdminRole) {
                    return true;
                }
            }

            if (method_exists($user, 'getAllPermissions')) {
                return $user->getAllPermissions()
                    ->pluck('name')
                    ->intersect(['admin-logs', 'exam-logs', 'exams'])
                    ->isNotEmpty();
            }
        } catch (\Throwable $exception) {
            return false;
        }

        return false;
    }

}
