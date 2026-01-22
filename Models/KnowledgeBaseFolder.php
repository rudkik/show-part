<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $id
 * @property integer $owner_id
 * @property integer $company_id
 * @property string $name
 * @property integer $parent_id
 * @property int $order
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Company $company
 * @property User $user
 * @property KnowledgeBaseMaterial[] $materials
 * @property KnowledgeBaseFolder $parent
 */
class KnowledgeBaseFolder extends Model
{
    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    /**
     * @var array
     */
    protected $fillable = ['owner_id', 'company_id', 'name', 'parent_id', 'order'];

    public $timestamps = true;

    protected $dates = ['created_at', 'updated_at'];

    public static function boot()
    {
        parent::boot();
        static::deleting(function(KnowledgeBaseFolder $folderToDelete) {
            $materials = KnowledgeBaseMaterial::where('folder_id', $folderToDelete->id)->get();
            foreach ($materials as $material){ $material->delete(); }
            $folders = KnowledgeBaseFolder::where('parent_id', $folderToDelete->id)->get();
            foreach ($folders as $folder){ $folder->delete(); }
            //$folderToDelete->delete();
        });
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
    public function materials()
    {
        return $this->hasMany('App\Models\KnowledgeBaseMaterial', 'folder_id');
    }

    public function parent()
    {
        return $this->belongsTo(__CLASS__, 'parent_id', 'id');
    }
}
