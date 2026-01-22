<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use TCG\Voyager\Traits\Translatable;

/**
 * App\Models\Project
 *
 * @property integer $id
 * @property integer $folder_id
 * @property integer $owner_id
 * @property integer $company_id
 * @property integer $type
 * @property string $name
 * @property string $descr
 * @property string $image
 * @property string $valid_before
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Company $company
 * @property ProjectFolder $folder
 * @property User $user
 * @property ProjectLeaner[] $leaners
 * @property string $typeName
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Project newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Project newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Project query()
 * @method static \Illuminate\Database\Eloquent\Builder|Project whereCompanyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Project whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Project whereFolderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Project whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Project whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Project whereOwnerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Project whereUpdatedAt($value)
 * @mixin \Eloquent
 * @property-read null $translated
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\ProjectSheet[] $sheets
 * @property-read int|null $sheets_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\TCG\Voyager\Models\Translation[] $translations
 * @property-read int|null $translations_count
 * @method static \Illuminate\Database\Eloquent\Builder|Project whereTranslation(string $field, string $operator, string $value = null, string $locales = null, string $default = true)
 * @method static \Illuminate\Database\Eloquent\Builder|Project withTranslation($locale = null, $fallback = true)
 * @method static \Illuminate\Database\Eloquent\Builder|Project withTranslations($locales = null, $fallback = true)
 */
class Project extends Model
{
    use Translatable;

    public const TYPE_TRAJECTORY = 0;
    public const TYPE_COURSE = 1;

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = true;

    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    /**
     * @var array
     */
    protected $fillable = ['folder_id', 'owner_id', 'company_id', 'name', 'descr', 'valid_before', 'image', 'type'];

    public $translatable = ['name', 'descr'];

    protected $dates = ['created_at', 'updated_at', 'valid_before'];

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
    public function folder()
    {
        return $this->belongsTo('App\Models\ProjectFolder', 'folder_id');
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
    public function sheets()
    {
        return $this->hasMany(ProjectSheet::class, 'project_id')
            ->orderBy('project_sheets.order', 'asc')
            ->orderBy('project_sheets.id', 'asc');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function leaners()
    {
        return $this->hasMany(ProjectLeaner::class, 'project_id')
            ->orderBy('project_leaners.created_at', 'asc');
    }

    public static function typesOptions(){
        return [
            self::TYPE_TRAJECTORY => 'Траектория обучения - последовательный формат',
            self::TYPE_COURSE => 'КУРС - можно проходить параллельно блоки ',
        ];
    }

    public function typeName(){
        $types = self::typesOptions();
        return $types[$this->type] ?? '';
    }
}
