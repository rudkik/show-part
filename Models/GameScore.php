<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $id
 * @property integer $company_id
 * @property int $type
 * @property int $score
 * @property string $created_at
 * @property string $updated_at
 * @property Company $company
 */
class GameScore extends Model
{
    const TYPE_VIEW_FILE = 0;
    const TYPE_PASS_TEST = 1;
    const TYPE_PASS_COURSE = 2;
    const TYPE_MEETING = 3;
    const TYPE_VIEW_VIDEO = 4;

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
    protected $fillable = ['company_id', 'type', 'score'];

    protected $dates = ['created_at', 'updated_at'];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function company()
    {
        return $this->belongsTo('App\Models\Company');
    }

    public static function getTypes(){
        return [
            self::TYPE_VIEW_FILE => [
                'title' => 'Просмотр теоретических материалов',
                'descr' => 'Пользователь получит баллы за просмотр отдельно назначенных материалов',
            ],
            self::TYPE_PASS_TEST => [
                'title' => 'Прохождение тестов',
                'descr' => 'Пользователь получит баллы при достижении проходного балла отдельно назначенных тестов',
            ],
            self::TYPE_PASS_COURSE => [
                'title' => 'Прохождение SCORM-курсов',
                'descr' => 'Пользователь получит баллы при завершении курсов',
            ],
            self::TYPE_MEETING => [
                'title' => 'Посещение мероприятий',
                'descr' => 'Пользователь получит баллы за посещение мероприятий',
            ],
            self::TYPE_VIEW_VIDEO => [
                'title' => 'Просмотр видео материалов',
                'descr' => 'Пользователь получит баллы за просмотр отдельно назначенных видео материалов',
            ],
        ];
    }

    public static function createDefaultScores($company_id){
        $scores = [
            self::TYPE_VIEW_FILE => 10,
            self::TYPE_PASS_TEST => 20,
            self::TYPE_PASS_COURSE => 20,
            self::TYPE_MEETING => 15,
            self::TYPE_VIEW_VIDEO => 10,
        ];

        foreach ($scores as $type => $score){
            $gameScore = new self();
            $gameScore->company_id = $company_id;
            $gameScore->type = $type;
            $gameScore->score = $score;
            $gameScore->save();
        }
    }
}
