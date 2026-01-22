<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\JoinClause;

/**
 * @property integer $id
 * @property integer $project_id
 * @property integer $leaner_id
 * @property integer $sheet_id
 * @property string $answer
 * @property mixed $data
 * @property string $started
 * @property string $finished
 * @property Leaner $leaner
 * @property Project $project
 * @property ProjectSheet $sheet
 * @property ProjectLeanerSituationalTaskReview[] $reviews
 * @property ProjectLeanerSituationalTaskReview[] $myReviews
 */
class ProjectLeanerSituationalTask extends Model
{
    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    public $timestamps = false;

    /**
     * @var array
     */
    protected $fillable = ['project_id', 'leaner_id', 'sheet_id', 'answer', 'data', 'started', 'finished'];

    protected $dates = ['started', 'finished'];

    protected $casts = [
        'data' => 'array',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function leaner()
    {
        return $this->belongsTo('App\Models\Leaner');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function project()
    {
        return $this->belongsTo('App\Models\Project');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function sheet()
    {
        return $this->belongsTo('App\Models\ProjectSheet', 'sheet_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function reviews()
    {
        return $this->hasMany('App\Models\ProjectLeanerSituationalTaskReview', 'answer_id');
    }

    public function myReviews(){
        $situationalTask = $this;
        return ProjectLeanerSituationalTaskReview::query()
            ->join('project_leaner_situational_tasks', function (JoinClause $join) use($situationalTask) {
                $join->on('project_leaner_situational_task_reviews.answer_id', '=', 'project_leaner_situational_tasks.id')
                    ->on('project_leaner_situational_tasks.sheet_id','=', \DB::raw($situationalTask->sheet_id))
                    ->on('project_leaner_situational_tasks.project_id','=', \DB::raw($situationalTask->project_id));
            })
            ->where('project_leaner_situational_task_reviews.leaner_id', $situationalTask->leaner_id);
    }

    public function start(){
        $this->started = Carbon::now();
        return $this->save();
    }

    public function finish(){
        $this->finished = Carbon::now();
        return $this->save();
    }
}
