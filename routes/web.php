<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\TrainingModuleController;
use App\Http\Controllers\UserTrainingController;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\TrainingSessionController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\UserExamController;
use App\Http\Controllers\MasterDocumentController;
use App\Http\Controllers\MasterQuestionController;
use App\Http\Controllers\ModuleLinkController;
use App\Http\Controllers\AuditLogController; // auditlog ADDED
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Artisan;



Route::get('/system-update', function () {
    try {
        Artisan::call('migrate', ['--force' => true]);
        $migrationOutput = Artisan::output();

        Artisan::call('optimize:clear');
        $cacheOutput = Artisan::output();

        return back()->with('success', 'System Updated Successfully! <br><strong>Migrations:</strong> ' . $migrationOutput . '<br><strong>Cache:</strong> ' . $cacheOutput);
    } catch (\Exception $e) {
        return back()->with('error', 'Update Failed: ' . $e->getMessage());
    }
})->name('system.update');


Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('login', [LoginController::class, 'login'])->name('login.post');
Route::get('register', [RegisterController::class, 'showRegistrationForm'])->name('register');
Route::post('register', [RegisterController::class, 'register'])->name('register.post');
Route::any('logout', [LoginController::class, 'logout'])->name('logout');


Route::group(['middleware' => ['auth', 'active.user']], function () {

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/dashboard/training-summary', [DashboardController::class, 'trainingSummary'])
        ->name('dashboard.training-summary');
    Route::get('/dashboard/refresher/{module}/document-tracking', [DashboardController::class, 'refresherDocumentTracking'])
        ->name('dashboard.refresher-document-tracking');

    Route::get('/help', [HelpController::class, 'index'])->name('help.index');

    Route::resource('users', UserController::class);
    Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');
    Route::get('/employee-allotment', [UserController::class, 'index'])
        ->name('employee.allotment');
    Route::post('/employee-allotment/remarks', [UserController::class, 'saveAllotmentRemarks'])
        ->name('employee.allotment.remarks');
    Route::resource('roles', RoleController::class);
    Route::resource('permissions', PermissionController::class);
    Route::resource('trainings', TrainingModuleController::class);
    Route::get('/additional-training', [TrainingModuleController::class, 'additionalTrainingIndex'])->name('additional-training');
    Route::get('/additional-training/create', [TrainingModuleController::class, 'createAdditional'])->name('additional-training.create');
    Route::get('/created-training-setup', [TrainingModuleController::class, 'index'])
        ->name('created-training-setup');

    Route::get('/created-annual-training', [TrainingModuleController::class, 'createdAnnualTrainingIndex'])->name('created-annual-training');
    Route::get('/annual-training', [TrainingModuleController::class, 'annualTrainingIndex'])->name('annual-training');
    Route::get('/annual-training/create', [TrainingModuleController::class, 'createAnnual'])->name('annual-training.create');
    Route::get('/annual-training/{parentId}/programs', [TrainingModuleController::class, 'annualTrainingPrograms'])
        ->whereNumber('parentId')
        ->name('annual-training.programs');
    Route::get('/created-annual-training/{parentId}/programs', [TrainingModuleController::class, 'createdAnnualTrainingPrograms'])
        ->whereNumber('parentId')
        ->name('created-annual-training.programs');
    Route::get('training-list', [TrainingModuleController::class, 'traininglist'])->name('training-list');
    Route::get('training-calendar', [TrainingModuleController::class, 'calendar'])->name('training-calendar');
    Route::get('training-calendar/events', [TrainingModuleController::class, 'calendarEvents'])->name('training-calendar.events');
    Route::get('attendace/{id}', [TrainingModuleController::class, 'traineeAttendace'])->name('attendance');
    Route::post('attendace/{id}', [TrainingModuleController::class, 'submitAttendace'])->name('attendance.submit');


    Route::get('trainee-progress/{program?}', [UserTrainingController::class, 'index'])
        ->where('program', 'induction|glp|functional')
        ->name('user.training.index');

    Route::get('trainee-progress/{user}/{training}', [UserTrainingController::class, 'show'])->name('user.training.show');
    Route::post('trainee-progress/{user}/{training}', [UserTrainingController::class, 'store'])->name('user.training.store');
    Route::get('report/user/{user}/training/{training_id}', [UserTrainingController::class, 'report'])->name('user.training.report');

    Route::get('report/training-certificate/{user}', [UserTrainingController::class, 'certificate'])
        ->name('user.training.certificate');

    Route::get('masters', [MasterController::class, 'index'])->name('masters.index');
    Route::post('masters/dept', [MasterController::class, 'storeDepartment'])->name('masters.dept.store');
    Route::delete('masters/dept/{department}', [MasterController::class, 'destroyDepartment'])->name('masters.dept.destroy');
    Route::post('masters/desg', [MasterController::class, 'storeDesignation'])->name('masters.desg.store');
    Route::delete('masters/desg/{designation}', [MasterController::class, 'destroyDesignation'])->name('masters.desg.destroy');

    Route::post('masters/venue', [MasterController::class, 'storeVenue'])->name('masters.venue.store');
    Route::delete('masters/venue/{venue}', [MasterController::class, 'destroyVenue'])->name('masters.venue.destroy');
    Route::post('masters/section', [MasterController::class, 'storeSection'])->name('masters.section.store');
    Route::delete('masters/section/{section}', [MasterController::class, 'destroySection'])->name('masters.section.destroy');
    Route::post('masters/sub-dept', [MasterController::class, 'storeSubDept'])->name('masters.subdept.store');
    Route::delete('masters/sub-dept/{subdept}', [MasterController::class, 'destroySubDept'])->name('masters.subdept.destroy');

    Route::get('masters/trainers', [MasterController::class, 'showTrainers'])->name('masters.trainers');

    Route::get('training-register', [TrainingSessionController::class, 'index'])->name('sessions.index');
    Route::post('training-register', [TrainingSessionController::class, 'store'])->name('sessions.store');
    Route::get('report/training-card/{user}', [TrainingSessionController::class, 'userReport'])->name('user.training.card');
    Route::patch('training-register/{id}/approve', [TrainingSessionController::class, 'approve'])->name('sessions.approve');

    Route::get('/trainings/{moduleId}/questions', [QuestionController::class, 'index'])->name('questions.manage');
    Route::post('/trainings/{moduleId}/questions', [QuestionController::class, 'sync'])->name('questions.sync');

    Route::get('/trainings/{id}/trainers', [TrainingModuleController::class, 'manageTrainers'])->name('manage-trainers');
    Route::post('/trainings/{id}/trainers', [TrainingModuleController::class, 'saveTrainers'])->name('trainings.save-trainers');

    Route::get('/trainings/{id}/users', [TrainingModuleController::class, 'manageUsers'])->name('manage-users');
    Route::post('/trainings/{id}/users', [TrainingModuleController::class, 'saveUsers'])->name('trainings.save-users');
    Route::patch('/trainings/{id}/toggle', [TrainingModuleController::class, 'toggleStatus'])->name('trainings.toggle-status');

    Route::get('/exam/list', [UserExamController::class, 'index'])->name('exam.list');
    Route::get('/exams/read/{moduleId}', [QuestionController::class, 'showReadingRoom'])->name('exams.read');
    Route::post('/exams/read/{moduleId}/complete', [QuestionController::class, 'completeReading'])->name('exams.read.complete');
    Route::post('/exams/read/{moduleId}/documents/{documentId}/complete', [QuestionController::class, 'completeAnnualDocument'])->name('exams.annual-document.complete');
    Route::get('/exams/take/{moduleId}', [QuestionController::class, 'takeExam'])->name('exams.take');
    Route::post('/exams/submit/{moduleId}', [QuestionController::class, 'submitExam'])->name('exams.submit');
    Route::get('/exams/result/{resultId}', [QuestionController::class, 'showResult'])->name('exams.result');
    Route::get('/exams/my-history', [QuestionController::class, 'userHistory'])->name('exams.history');

    Route::get('/admin/exam-logs', [QuestionController::class, 'adminLogs'])->name('admin.exams.logs');
    Route::get('/admin/exams/logs/{resultId}', [QuestionController::class, 'showExamDetails'])->name('admin.exams.details');

    Route::resource('master-documents', MasterDocumentController::class);
    Route::get('/master-documents/{id}/results', [MasterDocumentController::class, 'results'])->name('master-documents.results');
    Route::post('/master-documents/{id}/review', [MasterDocumentController::class, 'review'])->name('master-documents.review');

    Route::get('/exam/list', [UserExamController::class, 'index'])->name('exam.list');
    Route::get('/exams/take/{moduleId}', [QuestionController::class, 'takeExam'])->name('exams.take');

    Route::post('/exams/submit/{moduleId}', [QuestionController::class, 'submitExam'])->name('exams.submit');

    Route::get('/exams/result/{resultId}', [QuestionController::class, 'showResult'])->name('exams.result');
    Route::get('/exams/details/{resultId}', [QuestionController::class, 'showExamDetails'])->name('exams.details');
    Route::get('/exams/my-history', [QuestionController::class, 'userHistory'])->name('exams.history');

    Route::get('/admin/exam-logs', [QuestionController::class, 'adminLogs'])->name('admin.exams.logs');

    Route::resource('master-documents', MasterDocumentController::class);


    Route::get('/master-documents/{docId}/questions', [MasterQuestionController::class, 'index'])
        ->name('master-questions.index');

    Route::post('/master-documents/{docId}/questions/sync', [MasterQuestionController::class, 'sync'])
        ->name('master-questions.sync');

    Route::get('/trainings/{moduleId}/link-documents', [ModuleLinkController::class, 'showLinkPage'])
        ->name('admin.modules.linkDocs');
    Route::post('/trainings/{moduleId}/save-links', [ModuleLinkController::class, 'saveLinks'])
        ->name('admin.modules.saveLinks');


    // Route::patch('/notifications/{id}/read', function ($id) {

    //     $notification = \App\Models\Notification::findOrFail($id);

    //     $notification->update([
    //         'is_read' => true
    //     ]);

    //     return back();
    // })->name('notifications.read');
    Route::patch('/notifications/{id}/read', [TrainingModuleController::class, 'sendNotification'])
        ->name('notifications.read');
    Route::get('/notifications/unread', [NotificationController::class, 'unread'])
        ->name('notifications.unread');


    Route::post(
        '/trainer-training/{training}/accept',
        [TrainingModuleController::class, 'acceptTrainerTraining']
    )->name('trainer-training.accept');

    Route::post(
        '/trainer-training/{training}/reject',
        [TrainingModuleController::class, 'rejectTrainerTraining']
    )->name('trainer-training.reject');




    //  AUDIT LOG ROUTE 
    Route::get('/audit-logs', [AuditLogController::class, 'index'])
        ->name('audit.logs');

    Route::get('/trainings/{id}/audit-logs', [TrainingModuleController::class, 'auditLogs'])
        ->name('trainings.audit.logs');


    Route::get('/audit-logs/module/{id}', [App\Http\Controllers\AuditLogController::class, 'moduleLogs'])
        ->name('audit.logs.module');

    Route::get('/view-document/{id}', [MasterDocumentController::class, 'view'])
        ->name('documents.view');
});
