<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $answer_id
 * @property integer $leaner_id
 * @property boolean $rating
 * @property string $descr
 * @property string $created_at
 * @property string $updated_at
 * @property ProjectLeanerSituationalTask $situationalTask
 * @property Leaner $leaner
 */
class ProjectLeanerSituationalTaskReview extends Model
{
    protected $primaryKey = ['answer_id', 'leaner_id'];
    public $incrementing = false;
    public $timestamps = true;

    /**
     * @var array
     */
    protected $fillable = ['answer_id', 'leaner_id', 'rating', 'descr'];

    protected $dates = ['created_at', 'updated_at'];

    protected function setKeysForSaveQuery($query)
    {
        return $query->where('answer_id', $this->getAttribute('answer_id'))
            ->where('leaner_id', $this->getAttribute('leaner_id'));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function situationalTask()
    {
        return $this->belongsTo('App\Models\ProjectLeanerSituationalTask', 'answer_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function leaner()
    {
        return $this->belongsTo('App\Models\Leaner');
    }
}
