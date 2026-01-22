<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Peopleaps\Scorm\Model\ScormModel;
use TCG\Voyager\Traits\Translatable;


/**
 * App\Models\Course
 *
 * @property int $id
 * @property string $name
 * @property int $owner_id
 * @property int $company_id
 * @property int $active
 * @property array|null $course_id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property Company $company
 * @property User $user
 * @property-read null $translated
 * @property-read \Illuminate\Database\Eloquent\Collection|\TCG\Voyager\Models\Translation[] $translations
 * @property-read int|null $translations_count
 * @method static \Illuminate\Database\Eloquent\Builder|Course newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Course newQuery()
 * @method static \Illuminate\Database\Query\Builder|Course onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|Course query()
 * @method static \Illuminate\Database\Eloquent\Builder|Course whereActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Course whereCourseId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Course whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Course whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Course whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Course whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Course whereTranslation(string $field, string $operator, string $value = null, string $locales = null, string $default = true)
 * @method static \Illuminate\Database\Eloquent\Builder|Course whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Course withTranslation($locale = null, $fallback = true)
 * @method static \Illuminate\Database\Eloquent\Builder|Course withTranslations($locales = null, $fallback = true)
 * @method static \Illuminate\Database\Query\Builder|Course withTrashed()
 * @method static \Illuminate\Database\Query\Builder|Course withoutTrashed()
 * @mixin \Eloquent
 */
class Course extends Model
{
    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = true;

    use SoftDeletes;
    use Translatable;

    protected $fillable = [
        'active',
        'name',
        'owner_id',
        'company_id'
    ];

    protected $dates = [
        'created_at',
        'deleted_at',
        'updated_at',
    ];

    protected $casts = [
        'course_id' => 'array',
    ];

    // these attributes are translatable
    public $translatable = [
        'name',
    ];

    /**
     * The "booted" method of the model.
     *
     * @return void
     */
    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            $model->owner_id = \auth()->id();
            if(empty($model->company_id)){
                $model->company_id = \auth()->user()->company_id ?? null;
            }
        });
    }

    public function scorms(){
        $ids = [];
        if(!empty($this->course_id)){
            $courses = ScormModel::all()->whereIn('id', array_values($this->course_id));
            foreach ($this->course_id as $locale=>$cid){
                foreach ($courses as $course){
                    if($cid === $course->id){
                        $ids[$locale] = $course;
                    }
                }
            }
        }
        return $ids;
    }

    public static function getCoursesOptions(){
        return self::query()
            ->select(['id', 'name'])
            ->where('active', '=', 1)
            ->where('company_id', \Auth::user()->company_id)
            ->get()->toArray();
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
}
