<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $project_id
 * @property integer $leaner_id
 * @property integer $test_id
 * @property integer $iteration
 * @property integer $question_id
 * @property integer $variant_id
 * @property mixed $extra_data
 * @property string $created_at
 * @property string $updated_at
 * @property Leaner $leaner
 * @property Project $project
 * @property Test $test
 * @property TestQuestion $question
 * @property TestQuestionVariant $answer
 */
class ProjectLeanerTestAnswer extends Model
{
    protected $primaryKey = ['project_id', 'leaner_id', 'test_id', 'iteration', 'question_id', 'variant_id'];
    public $incrementing = false;
    public $timestamps = true;

    protected $dates = ['created_at', 'updated_at'];

    /**
     * @var array
     */
    protected $fillable = ['project_id', 'leaner_id', 'test_id', 'iteration', 'question_id', 'variant_id', 'extra_data'];

    protected $casts = [
        'extra_data' => 'array',
    ];

    protected function setKeysForSaveQuery($query)
    {
        return $query->where('project_id', $this->getAttribute('project_id'))
            ->where('leaner_id', $this->getAttribute('leaner_id'))
            ->where('test_id', $this->getAttribute('test_id'))
            ->where('iteration', $this->getAttribute('iteration'))
            ->where('question_id', $this->getAttribute('question_id'))
            ->where('variant_id', $this->getAttribute('variant_id'));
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

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function test()
    {
        return $this->belongsTo('App\Models\Test');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function question()
    {
        return $this->belongsTo('App\Models\TestQuestion', 'question_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function answer()
    {
        return $this->belongsTo('App\Models\TestQuestionVariant', 'variant_id');
    }
}
