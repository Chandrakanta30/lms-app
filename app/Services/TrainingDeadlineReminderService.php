<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\TrainingModule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TrainingDeadlineReminderService
{
    public function createForUser(User $user): void
    {
        $today = now()->startOfDay();
        $assignments = DB::table('training_user')
            ->join('training_modules', 'training_modules.id', '=', 'training_user.training_module_id')
            ->where('training_user.user_id', $user->id)
            ->where('training_modules.is_active', 1)
            ->select([
                'training_modules.id',
                'training_modules.name',
                'training_modules.end_date as module_end_date',
                'training_modules.end_time',
                'training_user.end_date as assignment_end_date',
            ])
            ->get();

        foreach ($assignments as $assignment) {
            $module = TrainingModule::find($assignment->id);

            if (!$module || $module->resolveTrainingStatusForUser($user) !== 'pending') {
                continue;
            }

            $endDate = $assignment->assignment_end_date ?: $assignment->module_end_date;

            if (!$endDate) {
                continue;
            }

            $deadline = $assignment->end_time
                ? Carbon::parse($endDate . ' ' . $assignment->end_time)
                : Carbon::parse($endDate)->endOfDay();

            $reminderType = match (true) {
                $deadline->isSameDay($today->copy()->addDay()) => 'training_deadline_tomorrow',
                $deadline->isSameDay($today) && now()->lte($deadline) => 'training_deadline_today',
                default => null,
            };

            if (!$reminderType) {
                continue;
            }

            $alreadySentToday = Notification::where('user_id', $user->id)
                ->where('training_id', $assignment->id)
                ->where('type', $reminderType)
                ->whereDate('created_at', $today->toDateString())
                ->exists();

            if ($alreadySentToday) {
                continue;
            }

            $when = $reminderType === 'training_deadline_today' ? 'today' : 'tomorrow';
            $timeText = $assignment->end_time
                ? ' by ' . Carbon::parse($assignment->end_time)->format('g:i A')
                : '';

            Notification::create([
                'user_id' => $user->id,
                'title' => $reminderType === 'training_deadline_today' ? 'Training Assignment Due Today' : 'Training Assignment Due Tomorrow',
                'message' => "Reminder: take the assignment for {$assignment->name}. It is due {$when}{$timeText}.",
                'type' => $reminderType,
                'training_id' => $assignment->id,
            ]);
        }
    }
}
