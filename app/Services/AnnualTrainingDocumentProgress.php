<?php

namespace App\Services;

use App\Models\TrainingModule;
use Illuminate\Support\Facades\DB;

class AnnualTrainingDocumentProgress
{
    public const BATCH_SIZE = 5;

    public function isAnnual(TrainingModule $module): bool
    {
        return (string) $module->is_anuual === '1' || !empty($module->annual_parent_id);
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
