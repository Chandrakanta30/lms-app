<?php

namespace App\Services;

use App\Models\TrainingModule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnnualTrainingDocumentProgress
{
    public const BATCH_SIZE = 5;

    public function isAnnual(TrainingModule $module): bool
    {
        return (string) $module->is_anuual === '1' || !empty($module->annual_parent_id);
    }

    /** Read current refresher document progress for the dashboard without creating progress rows. */
    public function dashboardSummary(?int $moduleId = null): Collection
    {
        $modules = TrainingModule::query()
            ->where('is_anuual', '1')
            ->whereNotNull('annual_parent_id')
            ->whereHas('trainees')
            ->with([
                'documents' => fn ($query) => $query->whereNotNull('master_documents.reviewed_at')
                    ->orderBy('master_documents.doc_name'),
                'trainees' => fn ($query) => $query->select('users.id', 'users.name')->orderBy('users.name'),
            ])
            ->orderByDesc('start_date')
            ->when($moduleId, fn ($query) => $query->whereKey($moduleId))
            ->get(['id', 'name', 'start_date', 'annual_parent_id', 'is_anuual']);

        if ($modules->isEmpty()) {
            return collect();
        }

        $progressByAssignment = DB::table('annual_training_document_progress')
            ->whereIn('exam_id', $modules->pluck('id'))
            ->get(['exam_id', 'user_id', 'document_id', 'status'])
            ->groupBy(fn ($row) => $row->exam_id . ':' . $row->user_id);

        return $modules->map(function (TrainingModule $module) use ($progressByAssignment) {
            $documents = $module->documents;

            $employees = $module->trainees->map(function ($employee) use ($module, $documents, $progressByAssignment) {
                $progress = $progressByAssignment->get($module->id . ':' . $employee->id, collect())->keyBy('document_id');
                $documentStatuses = $documents->map(function ($document) use ($progress) {
                    $status = $progress->get($document->id)->status ?? 'pending';

                    return (object) [
                        'name' => $document->doc_name,
                        'status' => $status === 'completed' ? 'completed' : 'pending',
                    ];
                });

                return (object) [
                    'id' => $employee->id,
                    'name' => $employee->name,
                    'total' => $documents->count(),
                    'completed' => $documentStatuses->where('status', 'completed')->count(),
                    'pending' => $documentStatuses->where('status', 'pending')->count(),
                    'documents' => $documentStatuses,
                ];
            });

            return (object) [
                'id' => $module->id,
                'name' => $module->name,
                'start_date' => $module->start_date,
                'employees' => $employees,
            ];
        });
    }

    /** Seed progress from the existing employee assignment and linked documents. */
    public function initialize(TrainingModule $module, int $userId): void
    {
        $documents = $module->documents()->whereNotNull('master_documents.reviewed_at')->orderBy('master_documents.id')->get();
        if ($documents->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($documents, $module, $userId) {
            foreach ($documents as $index => $document) {
                $day = intdiv($index, self::BATCH_SIZE) + 1;
                DB::table('annual_training_document_progress')->insertOrIgnore([
                    'user_id' => $userId,
                    'exam_id' => $module->id,
                    'document_id' => $document->id,
                    'unlock_day' => $day,
                    'status' => 'locked',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $first = DB::table('annual_training_document_progress')
                ->where('user_id', $userId)->where('exam_id', $module->id)->where('unlock_day', 1)
                ->where('status', 'locked')->get();
            foreach ($first as $row) {
                DB::table('annual_training_document_progress')->where('id', $row->id)->update([
                    'status' => 'unlocked', 'unlocked_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    /** Unlock at most the next batch, once the previous batch is complete and a new calendar day has begun. */
    public function unlockEligibleBatch(TrainingModule $module, int $userId): void
    {
        $this->initialize($module, $userId);
        $lastUnlockedDay = (int) DB::table('annual_training_document_progress')
            ->where('user_id', $userId)->where('exam_id', $module->id)
            ->whereIn('status', ['unlocked', 'completed'])->max('unlock_day');
        if ($lastUnlockedDay < 1) {
            return;
        }

        $previous = DB::table('annual_training_document_progress')
            ->where('user_id', $userId)->where('exam_id', $module->id)->where('unlock_day', $lastUnlockedDay)->get();
        if ($previous->isEmpty() || $previous->contains(fn ($row) => $row->status !== 'completed')) {
            return;
        }

        $latestCompletion = $previous->max('completed_at');
        if (!$latestCompletion || now()->toDateString() <= substr($latestCompletion, 0, 10)) {
            return;
        }

        DB::table('annual_training_document_progress')
            ->where('user_id', $userId)->where('exam_id', $module->id)
            ->where('unlock_day', $lastUnlockedDay + 1)->where('status', 'locked')
            ->update(['status' => 'unlocked', 'unlocked_at' => now(), 'updated_at' => now()]);
    }

    public function allCompleted(TrainingModule $module, int $userId): bool
    {
        $this->initialize($module, $userId);
        return DB::table('annual_training_document_progress')
            ->where('user_id', $userId)->where('exam_id', $module->id)
            ->where('status', '!=', 'completed')->doesntExist();
    }
}
