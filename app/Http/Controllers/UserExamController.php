<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\DocumentReadTracker;
use App\Models\TrainingModule;
use App\Models\ExamResult;

class UserExamController extends Controller
{
    public function index()
    {
        // Get only "Self Training" modules and include the user's latest attempt
        $modules = TrainingModule::with(['documents', 'examDocuments', 'latestResult' => function($q) {
            // Specify the table name here to avoid ambiguity
            $q->where('exam_results.user_id', auth()->id()); 
        }])
        // ->has('documents')
        ->whereHas('trainees', function($q) {
            // Specify the pivot table name here
            $q->where('training_user.user_id', auth()->id());
        })
        ->where('is_active', true)
        ->where('is_additional', false)
        ->whereDoesntHave('parent', fn ($query) => $query->where('is_additional', true))
        ->get();

        $trackerMap = DocumentReadTracker::where('user_id', auth()->id())
            ->whereIn('training_module_id', $modules->pluck('id'))
            ->get()
            ->keyBy('training_module_id');

        $modules->each(function ($module) use ($trackerMap) {
            $assignment = $module->currentAssignmentForUser(auth()->id());
            $latestResult = $assignment?->assessment_id
                ? $module->examResults()->where('user_id', auth()->id())->where('assessment_id', $assignment->assessment_id)->latest('created_at')->first()
                : null;
            $attemptCount = $assignment?->assessment_id
                ? app(\App\Services\AssessmentAttemptService::class)->attemptCount($assignment->assessment_id)
                : 0;
            $module->setRelation('latestResult', $latestResult);
            $requiredSeconds = $module->examRequiredReadingSeconds();
            $tracker = $trackerMap->get($module->id);

            if (!$tracker) {
                $tracker = new DocumentReadTracker([
                    'training_module_id' => $module->id,
                    'required_seconds' => $requiredSeconds,
                ]);
            } else {
                $tracker->required_seconds = max((int) $tracker->required_seconds, $requiredSeconds);
            }

            $module->setRelation('readTracker', $tracker);
            $module->reading_completed = $module->documents->isEmpty() || !is_null($tracker->completed_at);
            $module->retake_available = $attemptCount < 3 && (!$latestResult || !$latestResult->is_passed);

            if ($latestResult?->is_passed) {
                $module->assessment_state = 'completed';
            } elseif ($attemptCount >= 3) {
                $module->assessment_state = 'failed';
            } elseif ($module->isExpired()) {
                $module->assessment_state = 'expired';
            } elseif (!$module->reading_completed) {
                $module->assessment_state = 'read_documents';
            } elseif ($latestResult && !$latestResult->is_passed) {
                $module->assessment_state = 'retake_exam';
            } else {
                $module->assessment_state = 'take_exam';
            }
        });
    
        return view('users.exams.index', compact('modules'));
    }


    public function adminLogs()
    {
        $logs = ExamResult::with(['user', 'module'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return view('admin.exams.logs', compact('logs'));
    }
}
