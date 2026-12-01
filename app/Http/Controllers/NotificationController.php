<?php

namespace App\Http\Controllers;

use App\Services\TrainingDeadlineReminderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class NotificationController extends Controller
{
    public function unread(Request $request)
    {
        $user = $request->user();
        $reminderCheckKey = 'training-deadline-reminders:last-check:' . $user->id;

        if (Cache::add($reminderCheckKey, true, now()->addMinute())) {
            app(TrainingDeadlineReminderService::class)->createForUser($user);
        }

        $validated = $request->validate([
            'after_id' => ['nullable', 'integer', 'min:0'],
        ]);

        $notifications = $user->notifications()
            ->where('is_read', false)
            ->where('id', '>', $validated['after_id'] ?? 0)
            ->where(function ($query) {
                $query->whereNull('type')->orWhere('type', '!=', 'trainer_assignment');
            })
            ->orderBy('id')
            ->limit(50)
            ->get(['id', 'title', 'message', 'type', 'training_id']);

        return response()->json($notifications)->header('Cache-Control', 'no-store, private');
    }
}
