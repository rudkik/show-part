<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\ProjectFolder
 *
 * @property integer $id
 * @property string $name
 * @property integer $parent_id
 * @property int $order
 * @property string $created_at
 * @property string $updated_at
 * @property Project[] $projects
 * @property-read int|null $projects_count
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectFolder newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectFolder newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectFolder query()
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectFolder whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectFolder whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectFolder whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectFolder whereOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectFolder whereParentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectFolder whereUpdatedAt($value)
 * @mixin \Eloquent
 * @property int|null $owner_id
 * @property int $company_id
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectFolder whereCompanyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectFolder whereOwnerId($value)
 */
class ProjectFolder extends Model
{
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
    protected $fillable = ['name', 'parent_id', 'company_id', 'owner_id'];

    protected static function boot()
    {
        parent::boot();
        static::deleting(function(ProjectFolder $folderToDelete) {
            Project::where(['folder_id', $folderToDelete->id])->delete();
            self::where(['parent_id', $folderToDelete->id])->delete();
            $folderToDelete->delete();
      });
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function projects()
    {
        return $this->hasMany('App\Models\Project', 'folder_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function parent()
    {
        return $this->belongsTo(ProjectFolder::class, 'parent_id', 'id');
    }

    public static function getFoldersOptions($id=0){
        $folders = self::query()
            ->where('id', '<>', $id)
            ->where('company_id', \Auth::user()->company_id)
            ->orderByRaw('`parent_id`, `order`, `name`')
            ->get()->toArray();
        return self::buildOptionsList($folders);
    }

    private static function buildOptionsList(&$folders, $parentId = 0, $level = 0){
        $branch = [];
        foreach ($folders as &$folder) {
            if ($folder['parent_id'] == $parentId) {
                $branch[] = [[
                    'id' => $folder['id'],
                    'name' => $folder['name'],
                    'level' => $level
                ]];
                $branch[] = self::buildOptionsList($folders, $folder['id'], $level+1);
                unset($folder);
            }
        }
        return array_merge([], ...$branch);
    }
}
