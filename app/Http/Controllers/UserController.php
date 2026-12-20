<?php

namespace App\Http\Controllers;

use App\Models\SubDepartment;
use App\Models\User;
use App\Models\Designation;
use App\Models\Department;
use App\Models\ExamResult;
use App\Models\TrainingModule;
use App\Models\Notification;
use App\Services\TrainingDeadlineReminderService;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules;

class UserController extends Controller
{
    // 1. LIST ALL USERS
    public function index(Request $request)
    {
        // $users = User::with('roles')->latest()->paginate(10);



        $query = User::with(['department', 'designation', 'roles', 'creator'])->orderBy('id', 'desc');

        if (in_array($request->input('status'), ['active', 'inactive'], true)) {
            $query->where('status', $request->input('status'));
        }

        // Filter by Keyword (Name, User ID, or Email)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%$search%")
                    ->orWhere('corporate_id', 'LIKE', "%$search%")
                    ->orWhere('email', 'LIKE', "%$search%");
            });
        }

        // Filter by Internal ID
        if ($request->filled('internal_id')) {
            $query->where('internal_id', 'LIKE', '%' . $request->input('internal_id') . '%');
        }

        // Filter by Department
        if ($request->filled('department_id')) {
            $query->where('department_id', $request->department_id);
        }

        // Filter by Role (Spatie Permissions)
        if ($request->filled('role')) {
            $query->role($request->role);
        }

        $users = $query->paginate(10)->withQueryString(); // withQueryString keeps filters in pagination links

        // You'll need to pass these to the view for the dropdowns
        $departments = Department::all();
        $roles = Role::all();
        $canManageUserStatus = $this->canManageUserStatus();


        if ($request->routeIs('employee.allotment')) {
            abort_unless($this->canManageInternalIds(), 403, 'Unauthorized action.');

            return view('users.allotment', compact(
                'users',
            ));
        }
        return view('users.index', compact(
            'users',
            'departments',
            'roles',
            'canManageUserStatus'
        ));
    }

    public function saveAllotmentRemarks(Request $request)
    {
        abort_unless($this->canManageInternalIds(), 403, 'Unauthorized action.');

        $validated = $request->validate([
            'remarks' => 'nullable|array',
            'remarks.*' => 'nullable|string|max:2000',
        ]);

        foreach ($validated['remarks'] ?? [] as $userId => $remark) {
            User::whereKey($userId)->update(['remarks' => $remark]);
        }

        return redirect()->back()->with('success', 'Remarks saved successfully.');
    }

    private function canManageInternalIds(): bool
    {
        $allowedRoles = ['admin', 'super admin', 'super-admin', 'Super Admin', 'dqa'];

        return auth()->user()->getRoleNames()
            ->map(fn($role) => strtolower(trim($role)))
            ->intersect($allowedRoles)
            ->isNotEmpty();
    }

    public function updateStatus(Request $request, User $user)
    {
        abort_unless($this->canManageUserStatus(), 403, 'Unauthorized action.');

        $validated = $request->validate([
            'status' => 'required|in:active,inactive',
        ]);

        DB::transaction(function () use ($user, $validated) {
            $user->update($validated);

            if ($validated['status'] === 'inactive') {
                $user->trainings()->detach();
                $user->modules()->detach();
            }
        });

        return redirect()->back()->with('success', 'User status updated successfully.');
    }

    private function canManageUserStatus(): bool
    {
        return auth()->user()->getRoleNames()
            ->map(fn ($role) => strtolower(trim($role)))
            ->intersect(['admin', 'super admin', 'super-admin'])
            ->isNotEmpty();
    }

    // 2. SHOW CREATE FORM
    public function create()
    {
        $roles = Role::all();

        $departments = Department::all();
        $designations = Designation::all();
        $subdepartments = SubDepartment::all();

        return view('users.create', compact('roles', 'departments', 'designations', 'subdepartments'));
    }

    // 2A. SHOW USER PROFILE
    public function show(User $user)
    {
        $user->load(['department', 'designation', 'roles', 'trainings']);

        $examResults = ExamResult::with('module')
            ->where('user_id', $user->id)
            ->latest()
            ->take(6)
            ->get();

        $stats = [
            'roles' => $user->roles->count(),
            'trainings' => $user->trainings->count(),
            'passed_exams' => $examResults->where('is_passed', true)->count(),
            'failed_exams' => $examResults->where('is_passed', false)->count(),
        ];

        return view('users.show', compact('user', 'examResults', 'stats'));
    }

    // 3. STORE NEW USER
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:users,email',   // make email nullable
            'corporate_id' => 'required|string|unique:users,corporate_id',
            'internal_id' => 'nullable|string|unique:users,internal_id',  // add interanl id
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'roles' => 'required|array',
            'roles.*' => 'exists:roles,name',  //for internalid validation
            'department_id' => 'nullable|exists:departments,id',
            'subdepartment_id' => 'nullable|exists:sub_departments,id',
            'designation_id' => 'nullable|exists:designations,id',
            'qualification' => 'nullable|string',
            'job_description' => 'nullable|string',
            'experience_years' => 'nullable|integer',
        ]);


        $userData = $request->only([
            'name',
            'email',
            'department_id',
            'subdepartment_id',
            'designation_id',
            'qualification',
            'job_description',
            'experience_years',
            'corporate_id',
            'internal_id'
        ]);

        if ($request->filled('password')) {
            $userData['password'] = Hash::make($request->password);
        }
        $userData['is_trainer'] = $request->has('is_trainer') ? 1 : 0;
        $userData['created_by'] = auth()->id();
        $user = User::create($userData);
        // $user = User::create([
        //     'name' => $request->name,
        //     'email' => $request->email,
        //     'password' => Hash::make($request->password),
        // ]);

        $user->assignRole($request->roles);
        $this->autoEnrollUserInMatchingTrainings($user);
        return redirect()->route('users.index')->with('success', 'User created successfully.');
    }

    // 4. SHOW EDIT FORM
    public function edit(User $user)
    {
        $roles = Role::all();
        $departments = Department::all();
        $designations = Designation::all();
        $subdepartments = SubDepartment::all();
        $userRoles = $user->roles->pluck('name')->toArray();
        return view('users.create', compact('user', 'roles', 'userRoles', 'departments', 'designations', 'subdepartments'));
    }

    // 5. UPDATE USER
    public function update(Request $request, User $user)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:users,email,' . $user->id,  // make email nullable and allow current user's email
            'corporate_id' => 'required|string|unique:users,corporate_id,' . ($user->id ?? ''),
            'internal_id' => 'nullable|string|unique:users,internal_id,' . $user->id,   // add internal id updataion
            'roles' => 'required|array',
            'department_id' => 'nullable|exists:departments,id',
            'subdepartment_id' => 'nullable|exists:sub_departments,id',
            'designation_id' => 'nullable|exists:designations,id',
            'qualification' => 'nullable|string',
            'job_description' => 'nullable|string',
            'experience_years' => 'nullable|integer|min:0',
        ]);

        // 1. Prepare the data for update
        $userData = $request->only([
            'name',
            'email',
            'department_id',
            'subdepartment_id',
            'designation_id',
            'qualification',
            'job_description',
            'experience_years',
            'corporate_id',
            'internal_id',
        ]);

        // 2. Handle password only if it's provided
        if ($request->filled('password')) {
            $userData['password'] = Hash::make($request->password);
        }

        $userData['is_trainer'] = $request->has('is_trainer') ? 1 : 0;
        // 3. Update the User Model (CRITICAL: This was missing)
        $user->update($userData);

        // 4. Sync Spatie Roles
        $user->syncRoles($request->roles);
        $this->autoEnrollUserInMatchingTrainings($user);

        return redirect()->route('users.index')->with('success', 'User updated successfully.');
    }

    // 6. DELETE USER
    public function destroy(User $user)
    {
        try {
            DB::transaction(function () use ($user) {
                $user->delete();
            });

            return redirect()->route('users.index')->with('success', 'User deleted.');
        } catch (QueryException $e) {
            return redirect()->route('users.index')->with(
                'error',
                'This user cannot be deleted because other training records still reference them. Please remove or reassign those records first.'
            );
        }
    }

    private function autoEnrollUserInMatchingTrainings(User $user): void
    {
        if ($user->status !== 'active' || (int) $user->is_trainer === 1 || !$user->hasRole('Trainee')) {
            return;
        }

        $dqaDepartmentId = Department::where('name', 'Development Quality Assurance')->value('id');

        $matchingTrainings = TrainingModule::query()
            ->where('is_anuual', '1')
            ->where(function ($query) use ($user, $dqaDepartmentId) {
                if (!empty($user->department_id) && !empty($user->subdepartment_id)) {
                    $query->where(function ($normalQuery) use ($user) {
                        $normalQuery->where('department_id', $user->department_id)
                            ->whereJsonContains('subdepartment_id', (int) $user->subdepartment_id);
                    });
                }

                if (!empty($dqaDepartmentId)) {
                    $query->orWhere('department_id', $dqaDepartmentId);
                }
            })
            ->get(['id', 'name', 'is_active']);

        if ($matchingTrainings->isEmpty()) {
            return;
        }

        $syncData = [];
        foreach ($matchingTrainings as $training) {
            $assessmentId = DB::table('training_user')
                ->where('training_module_id', $training->id)
                ->where('user_id', $user->id)
                ->value('assessment_id');

            $syncData[$training->id] = [
                'status' => 'pending',
                'start_date' => null,
                'end_date' => null,
                'assessment_id' => $assessmentId ?: app(\App\Services\AssessmentAttemptService::class)->newAssessmentId(),
            ];
        }

        $existingTrainingIds = $user->trainings()->pluck('training_modules.id')->toArray();
        $user->trainings()->syncWithoutDetaching($syncData);
        $newlyEnrolledIds = array_diff(array_keys($syncData), $existingTrainingIds);

        foreach ($matchingTrainings as $training) {
            if (!in_array($training->id, $newlyEnrolledIds, true)) {
                continue;
            }

            if ((int) $training->is_active === 1) {
                Notification::create([
                    'user_id' => $user->id,
                    'title' => 'New Training Assigned',
                    'message' => 'You have been assigned to training: ' . $training->name,
                    'type' => 'training_assigned',
                    'training_id' => $training->id,
                ]);
            }
        }

        app(TrainingDeadlineReminderService::class)->createForUser($user);
    }


}
