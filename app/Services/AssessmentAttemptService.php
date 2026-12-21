<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AssessmentAttemptService
{
    public function newAssessmentId(): string
    {
        do {
            $assessmentId = (string) random_int(10000000, 99999999);
        } while (DB::table('training_user')->where('assessment_id', $assessmentId)->exists());

        return $assessmentId;
    }

    public function attemptCount(string $assessmentId): int
    {
        return DB::table('exam_results')->where('assessment_id', $assessmentId)->count();
    }
}
