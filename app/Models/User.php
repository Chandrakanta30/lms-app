<?php

namespace App\Models;

use App\Models\Notification;


// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    protected $fillable = [
        'name',
        'email',
        'password',
        'department_id',
        'subdepartment_id',
        'designation_id',
        'qualification',
        'job_description',
        'experience_years',
        'is_trainer',
        'corporate_id',
        'internal_id',
        'created_by',
        'remarks',
        'status',
    ];
    use HasFactory, Notifiable;
    use HasRoles;
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function trainings()
    {
        // return $this->belongsToMany(TrainingModule::class, 'user_trainings')
        //     ->withPivot('interacted_person', 'designation', 'comments', 'is_completed', 'completed_at')
        //     ->withTimestamps();

        return $this->belongsToMany(TrainingModule::class, 'training_user', 'user_id', 'training_module_id')
            ->withPivot('status', 'assessment_id', 'start_date', 'end_date', 'attendance_status', 'attendance_marked_at', 'attendance_marked_by', 'attendance_duration', 'reassigned_at', 'reassignment_mode', 'reassignment_note', 'reassigned_from_training_id');
    }


    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function designation()
    {
        return $this->belongsTo(Designation::class);
    }


    // public function modules(){
    //     return $this->belongsToMany(
    //         TrainingModule::class,
    //         'training_user',
    //         'user_id',
    //         'training_module_id'
    //     )->withPivot('status', 'start_date', 'end_date', 'attendance_status', 'attendance_marked_at', 'attendance_marked_by');
    // }
    public function modules()
    {
        return $this->belongsToMany(
            TrainingModule::class,
            'trainer_training',
            'user_id',
            'training_module_id'
        )->withPivot('start_date', 'end_date', 'acceptance_status')
            ->withTimestamps();
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    public function examResults()
    {
        return $this->hasMany(ExamResult::class);
    }

    public function creator()
    {
        return $this->belongsTo(self::class, 'created_by');
    }
}
