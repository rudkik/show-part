<?php

namespace App\Models;

use App\Notifications\LeanerCreation;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * App\Models\User
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property int $latest_company_id
 * @property string|null $avatar
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @property Company $latest_company
 * @property CompanyPosition $position
 *
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection|\Illuminate\Notifications\DatabaseNotification[] $notifications
 * @property-read int|null $notifications_count
 * @method static \Database\Factories\UserFactory factory(...$parameters)
 * @method static \Illuminate\Database\Eloquent\Builder|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User query()
 * @method static \Illuminate\Database\Eloquent\Builder|User whereAvatar($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmailVerifiedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Leaner extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $guards = ['front'];

    public $orig_password = '';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'latest_company_id',
        'password',
    ];

    protected $dates = ['created_at', 'updated_at', 'email_verified_at'];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function sendEmailCreatedNotification(){
        $this->notify(new LeanerCreation($this->orig_password));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function latest_company()
    {
        return $this->belongsTo('App\Models\Company', 'latest_company_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function position()
    {
        return $this->belongsTo('App\Models\CompanyPosition', 'position_id');
    }

    public function total_scores(){
        return GameLeanerScore::query()->where('leaner_id', $this->id)->sum('score') ?? 0;
    }

    public function total_projects(){
        return ProjectLeaner::query()->where('leaner_id', $this->id)->distinct()->count('project_id') ?? 0;
    }

    public function getCompanySettings(){
        $settings = $this->latest_company_id ? Company::getSettings($this->latest_company_id) : [];
        return $settings ?? [];
    }

    public function refresh_latest_company_id(){
        $projects = ProjectLeaner::query()
            ->with(['project'])
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->where('leaner_id', '=', $this->id ?? 0)
            ->orderBy('projects.updated_at', 'desc')
            ->get();
        $company_id = 0;
        foreach ($projects as $project){
            if($project->project->company_id){
                $company_id = $project->project->company_id;
                break;
            }
        }
        if($company_id){
            $this->latest_company_id = $company_id;
            $this->save();
            return $company_id;
        }

        return 0;
    }

    public function removeAvatar(){
        if($this->avatar && \Storage::disk(config('voyager.storage.disk'))->exists($this->avatar)){
            \Storage::disk(config('voyager.storage.disk'))->delete($this->avatar);
            return $this->update(['avatar' => '']);
        }
        return false;
    }
}
