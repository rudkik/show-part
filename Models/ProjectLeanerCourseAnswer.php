<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $project_id
 * @property integer $leaner_id
 * @property integer $course_id
 * @property mixed $answer
 * @property string $created_at
 * @property string $updated_at
 * @property Course $course
 * @property Leaner $leaner
 * @property Project $project
 */
class ProjectLeanerCourseAnswer extends Model
{
    protected $primaryKey = ['project_id', 'leaner_id', 'course_id'];
    public $incrementing = false;
    public $timestamps = true;

    protected $dates = ['created_at', 'updated_at'];

    /**
     * @var array
     */
    protected $fillable = ['project_id', 'leaner_id', 'course_id', 'answer'];

    protected $casts = [
        'answer' => 'array',
    ];

    protected function setKeysForSaveQuery($query)
    {
        return $query->where('project_id', $this->getAttribute('project_id'))
            ->where('leaner_id', $this->getAttribute('leaner_id'))
            ->where('course_id', $this->getAttribute('course_id'));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function course()
    {
        return $this->belongsTo('App\Models\Course');
    }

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
}
