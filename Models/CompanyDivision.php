<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $id
 * @property integer $parent_id
 * @property integer $company_id
 * @property string $name
 * @property integer $order
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Company $company
 * @property CompanyDivision $parent
 * @property CompanyDivision[] $children
 * @property CompanyPosition[] $positions
 */
class CompanyDivision extends Model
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
    protected $fillable = ['parent_id', 'company_id', 'name', 'order'];

    public $timestamps = true;

    protected $dates = ['created_at', 'updated_at'];

    protected static function boot()
    {
        parent::boot();
        static::deleting(function(CompanyDivision $folderToDelete) {
            CompanyPosition::where(['division_id', $folderToDelete->id])->delete();
            self::where(['parent_id', $folderToDelete->id])->delete();
            $folderToDelete->delete();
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
    public function parent()
    {
        return $this->belongsTo('App\Models\CompanyDivision', 'parent_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function children()
    {
        return $this->hasMany('App\Models\CompanyDivision', 'parent_id')->orderBy('company_divisions.order');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function positions()
    {
        return $this->hasMany('App\Models\CompanyPosition', 'division_id')->orderBy('company_positions.order');
    }

    public static function getOptions($id=0){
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
