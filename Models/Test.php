<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use TCG\Voyager\Traits\Translatable;

/**
 * @property integer $id
 * @property integer $owner_id
 * @property integer $company_id
 * @property string $name
 * @property string $descr
 * @property string $deleted_at
 * @property string $created_at
 * @property string $updated_at
 * @property Company $company
 * @property User $user
 * @property TestQuestion[] $questions
 */
class Test extends Model
{
    use Translatable, SoftDeletes;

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
    protected $fillable = ['owner_id', 'company_id', 'name', 'descr', 'deleted_at', 'created_at', 'updated_at'];

    public $translatable = ['name', 'descr'];

    protected $dates = ['created_at', 'updated_at', 'deleted_at'];

    protected static function boot()
    {
        static::creating(function ($model) {
            $model->owner_id = \Auth::id();
            if(empty($model->company_id)){
                $model->company_id = \Auth::user()->company_id ?? null;
            }
        });

        parent::boot();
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
    public function user()
    {
        return $this->belongsTo('App\Models\User', 'owner_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function questions()
    {
        return $this->hasMany('App\Models\TestQuestion');
    }

    public static function getTestOptions(){
        return self::query()
            ->leftJoin('test_questions', 'test_questions.test_id', '=', 'tests.id')
            ->select(['tests.id', 'tests.name', DB::raw('COUNT(test_questions.id) as q')])
            //->where('deleted_at', 'IS', null)
            ->whereNull('test_questions.deleted_at')
            ->where('tests.company_id', \Auth::user()->company_id)
            ->groupBy('tests.id')
            ->get()->toArray();
    }

    public static function humanizeTime($time){
        if(empty($time)){ return ''; }

        $time = explode(":", $time);
        $time = array_map('intval', $time);
        $res = '';
        if(!empty($time[0])){
            $res .= trans_choice('carbon.hour', $time[0], ['count' => $time[0]]);
        }
        if(!empty($time[1])){
            $res .= ' ' . trans_choice('carbon.minute', $time[1], ['count' => $time[1]]);
        }
        if(!empty($time[2])){
            $res .= ' ' . trans_choice('carbon.second', $time[2], ['count' => $time[2]]);
        }
        return trim($res);
    }
}
