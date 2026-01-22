<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use TCG\Voyager\Traits\Translatable;

/**
 * App\Models\Company
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $logo
 * @property array|null $settings
 * @property array|null $limits
 * @property int $active
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read null $translated
 * @property-read \Illuminate\Database\Eloquent\Collection|\TCG\Voyager\Models\Translation[] $translations
 * @property-read int|null $translations_count
 * @method static \Illuminate\Database\Eloquent\Builder|Company newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Company newQuery()
 * @method static \Illuminate\Database\Query\Builder|Company onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|Company query()
 * @method static \Illuminate\Database\Eloquent\Builder|Company whereActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Company whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Company whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Company whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Company whereLogo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Company whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Company whereTranslation(string $field, string $operator, string $value = null, string $locales = null, string $default = true)
 * @method static \Illuminate\Database\Eloquent\Builder|Company whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Company withTranslation($locale = null, $fallback = true)
 * @method static \Illuminate\Database\Eloquent\Builder|Company withTranslations($locales = null, $fallback = true)
 * @method static \Illuminate\Database\Query\Builder|Company withTrashed()
 * @method static \Illuminate\Database\Query\Builder|Company withoutTrashed()
 * @mixin \Eloquent
 *
 * @property CompanyDivision[] $divisions
 * @property User[] $projectManagers
 */
class Company extends Model
{
    const LIMIT_SCORMS = 0;
    const LIMIT_LEANERS = 1;
    const LIMIT_HDD = 2;
    const LIMIT_TESTS = 3;
    const LIMIT_PROJECTS = 4;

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
        'slug',
        'logo'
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

    protected $casts = [
        'settings' => 'array',
        'limits' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();
        static::created(function ($model) {
            GameBadge::createDefaultBadges($model->id);
            GameScore::createDefaultScores($model->id);
        });
    }

    public static function getSettings($company_id){
        return Cache::rememberForever('company_settings_'.$company_id, static function() use ($company_id){
            $company = self::whereId($company_id)->first();
            return $company->settings ?? [];
        });
    }

    public static function getLimits($company_id){
        return Cache::rememberForever('company_limits_'.$company_id, static function() use ($company_id){
            $company = self::whereId($company_id)->first();
            return $company->limits ?? [];
        });
    }

    /*public function setNameAttribute($value){
        $this->attributes['name'] = $value;
        if(empty($this->attributes['slug']) && !empty($value)){
            $this->attributes['slug'] = str_slug($value);
        }
    }*/

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function divisions()
    {
        return $this->hasMany('App\Models\CompanyDivision', 'company_id')->orderBy('company_divisions.order');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function projectManagers()
    {
        return $this->hasMany('App\Models\User', 'company_id')
            ->leftJoin('roles', 'roles.id', '=', 'users.role_id')
            ->where('roles.name', 'projectManager');
    }

    public static function getLimitTypes(){
        return [
            self::LIMIT_SCORMS => 'Лимит скорм курсов',
            self::LIMIT_LEANERS => 'Лимит участников',
            self::LIMIT_HDD => 'Лимит диска',
            self::LIMIT_TESTS => 'Лимит тестов',
            self::LIMIT_PROJECTS => 'Лимит проектов',
        ];
    }

}
