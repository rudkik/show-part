<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $leaner_id
 * @property integer $sheet_id
 * @property string $started
 * @property string $finished
 *
 * @property Leaner $leaner
 * @property ProjectSheet $sheet
 */
class ProjectLeanerSheetStatus extends Model
{
    protected $primaryKey = ['leaner_id', 'sheet_id'];
    public $incrementing = false;
    public $timestamps = false;

    protected $dates = ['started', 'finished'];

    /**
     * @var array
     */
    protected $fillable = ['leaner_id', 'sheet_id', 'started', 'finished'];

    protected function setKeysForSaveQuery($query)
    {
        return $query->where('leaner_id', $this->getAttribute('leaner_id'))
            ->where('sheet_id', $this->getAttribute('sheet_id'));
    }

    protected static function boot()
    {
        parent::boot();
        static::saved(function (ProjectLeanerSheetStatus $model) {
            if(!empty($model->finished)){
                $unfinished_sheets = ProjectSheet::query()
                    ->leftJoin('project_leaner_sheet_statuses', function($join) use ($model){
                        $join->on('project_leaner_sheet_statuses.sheet_id', '=', 'project_sheets.id')
                            ->on('project_leaner_sheet_statuses.leaner_id', '=', \DB::raw($model->leaner_id));
                    })
                    ->where('project_sheets.project_id', $model->sheet->project_id)
                    ->whereNull('project_leaner_sheet_statuses.finished')
                    ->distinct()->count('project_sheets.id');
                if($unfinished_sheets <= 0){
                    $projectLeaner = ProjectLeaner::query()
                        ->where('project_id', $model->sheet->project_id)
                        ->where('leaner_id', $model->leaner_id)
                        ->whereNotIn('state', [ProjectLeaner::STATE_FINISH, ProjectLeaner::STATE_EXPIRED])
                        ->first();
                    if($projectLeaner){
                        $projectLeaner->state = ProjectLeaner::STATE_FINISH;
                        $projectLeaner->save();
                    }
                }
            }
        });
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
    public function sheet()
    {
        return $this->belongsTo('App\Models\ProjectSheet', 'sheet_id');
    }
}
