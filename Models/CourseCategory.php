<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use TCG\Voyager\Traits\Translatable;

/**
 * App\Models\CourseCategory
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property int $owner_id
 * @property int $company_id
 * @property int $order
 * @property int $active
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property Company $company
 * @property User $user
 * @property-read null $translated
 * @property-read \Illuminate\Database\Eloquent\Collection|\TCG\Voyager\Models\Translation[] $translations
 * @property-read int|null $translations_count
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory newQuery()
 * @method static \Illuminate\Database\Query\Builder|CourseCategory onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory query()
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory whereActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory whereOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory whereParentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory whereTranslation(string $field, string $operator, string $value = null, string $locales = null, string $default = true)
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory withTranslation($locale = null, $fallback = true)
 * @method static \Illuminate\Database\Eloquent\Builder|CourseCategory withTranslations($locales = null, $fallback = true)
 * @method static \Illuminate\Database\Query\Builder|CourseCategory withTrashed()
 * @method static \Illuminate\Database\Query\Builder|CourseCategory withoutTrashed()
 * @mixin \Eloquent
 *
 */
class CourseCategory extends Model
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
