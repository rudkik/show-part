<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $id
 * @property integer $project_id
 * @property integer $certificate_id
 * @property mixed $event
 * @property mixed $data
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Certificate $certificate
 * @property Project $project
 */
class ProjectCertificate extends Model
{
    const EVENT_FINISH_PROJECT = 0;
    const EVENT_PASS_COURSE = 1;
    const EVENT_PASS_TEST = 2;
    //const EVENT_VIEW_FILE = 1;

    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    /**
     * @var array
     */
    protected $fillable = ['project_id', 'certificate_id', 'event', 'data'];

    public $timestamps = true;

    protected $dates = ['created_at', 'updated_at'];

    protected $casts = [
        'data'=>'array',
        'event'=>'array'
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function certificate()
    {
        return $this->belongsTo('App\Models\Certificate');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function project()
    {
        return $this->belongsTo('App\Models\Project');
    }

    public static function getEvents(){
        return [
            self::EVENT_FINISH_PROJECT => 'Завершен проект',
            self::EVENT_PASS_COURSE => 'Пройдено обучение (SCORM)',
            self::EVENT_PASS_TEST => 'Пройдено тестирование',
        ];
    }

    public function eventForName(){
        $res = '';
        $events = $this->event;
        if(!is_array($events)){ $events = [$events]; }
        $event_names = [];
        foreach ($events as $event){
            switch ($this->event){
                case self::EVENT_FINISH_PROJECT:
                    $event_names[] = 'прохождение';
                    break;
                case self::EVENT_PASS_COURSE:
                    $course = Course::query()
                        ->where('id', $this->data['course_id'] ?? 0)
                        ->first();
                    if($course){
                        $event_names[] = 'завершение курса ' . $course->name;
                    }
                    break;
                case self::EVENT_PASS_TEST:
                    $test = Test::query()->where('id', $this->data['test_id'] ?? 0)->first();
                    if($test){
                        $event_names[] = 'завершение тестирования ' . $test->name;
                    }
                    break;
            }
        }
        return implode(' и ', $event_names) . ' обучения ' . $this->project->name;
    }
}
