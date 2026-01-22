<?php

namespace App\Models;

use App\Notifications\LeanerNewBadge;
use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $id
 * @property integer $leaner_id
 * @property integer $company_id
 * @property integer $project_id
 * @property integer $sheet_id
 * @property int $type
 * @property int $score
 * @property mixed $data
 * @property string $created_at
 * @property string $updated_at
 * @property Company $company
 * @property Leaner $leaner
 * @property Project $project
 * @property ProjectSheet $sheet
 */
class GameLeanerScore extends Model
{
    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    public $timestamps = true;

    /**
     * @var array
     */
    protected $fillable = ['leaner_id', 'company_id', 'project_id', 'sheet_id', 'type', 'score', 'data'];

    protected $casts = [ 'data' => 'array' ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function(GameLeanerScore $leanerScore) {
            if($leanerScore->score>0){
                $totalScores = $leanerScore->leaner->total_scores();
                $badges = GameBadge::query()
                    ->where('score', '>', $totalScores)
                    ->where('score', '<=', $totalScores + $leanerScore->score)
                    ->get();
                if(!empty($badges)){
                    foreach ($badges as $badge){
                        $leanerScore->leaner->notify(new LeanerNewBadge($badge, $leanerScore->project));
                    }
                }
            }
        });
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function company()
    {
        return $this->belongsTo('App\Models\Company');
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
    public function sheet()
    {
        return $this->belongsTo('App\Models\ProjectSheet');
    }

    public function getDescr(){
        $descr = '';
        switch ($this->type){
            case GameScore::TYPE_VIEW_FILE:
                $descr = 'Просмотр теоретического материала <b>"'.$this->data['name'][app()->getLocale()].'"</b>';
                break;
            case GameScore::TYPE_PASS_TEST:
                $descr = 'Пройдено тестирование <b>"'.$this->data['name'][app()->getLocale()].'"</b>';
                break;
            case GameScore::TYPE_PASS_COURSE:
                $descr = 'Пройден SCORM-курс <b>"'.$this->data['name'][app()->getLocale()].'"</b>';
                break;
            case GameScore::TYPE_MEETING:
                $descr = 'Посещено мероприятие <b>"'.$this->data['name'][app()->getLocale()].'"</b>';
                break;
            case GameScore::TYPE_VIEW_VIDEO:
                $descr = 'Просмотр видео материала <b>"'.$this->data['name'][app()->getLocale()].'"</b>';
                break;
        }
        if($this->project){
            $descr .= ',<br>проекта <b>"'.$this->project->name.'"</b>';
        }
        return $descr;
    }
}
