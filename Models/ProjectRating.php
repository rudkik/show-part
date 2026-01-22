<?php

namespace App\Models;

use App\Notifications\LeanerAddsToProject;
use App\Notifications\LeanerRateProject;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProjectRating extends Model
{
    use \Awobaz\Compoships\Compoships;

    protected $primaryKey = ['project_id', 'leaner_id'];
    public $incrementing = false;
    public $timestamps = true;

    protected $fillable = ['project_id', 'leaner_id', 'rating', 'descr'];

    protected $dates = ['created_at', 'updated_at'];

    protected static function boot()
    {
        parent::boot();
        self::created(function (ProjectRating $projectRating) {
            $projectRating->project->user->notify(new LeanerRateProject($projectRating));
        });
    }

    public function project_leaner()
    {
        return $this->hasOne(ProjectLeaner::class, ['project_id', 'leaner_id'], ['project_id', 'leaner_id']);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function leaner()
    {
        return $this->belongsTo(Leaner::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function project()
    {
        return $this->belongsTo(Project::class);
    }
}
