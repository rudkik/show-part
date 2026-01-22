<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * @property integer $id
 * @property integer $folder_id
 * @property integer $owner_id
 * @property integer $company_id
 * @property string $name
 * @property boolean $is_local
 * @property string $link
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Company $company
 * @property KnowledgeBaseFolder $folder
 * @property User $owner
 */
class KnowledgeBaseMaterial extends Model
{
    public const TYPE_FILE = 1;
    public const TYPE_LINK = 0;

    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    /**
     * @var array
     */
    protected $fillable = ['folder_id', 'owner_id', 'company_id', 'name', 'is_local', 'link'];

    public $timestamps = true;

    protected $dates = ['created_at', 'updated_at'];

    protected static function boot()
    {
        parent::boot();
        static::deleting(function(KnowledgeBaseMaterial $material) {
            if($material->is_local){
                $disk = config('voyager.storage.disk', 'public');
                $base_url = Storage::disk($disk)->url('');
                $file_name = str_replace($base_url, '', $material->link);
                Storage::disk($disk)->delete($file_name);
            }
            //$material->delete();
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
    public function folder()
    {
        return $this->belongsTo('App\Models\KnowledgeBaseFolder', 'folder_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function owner()
    {
        return $this->belongsTo('App\Models\User', 'owner_id');
    }
}
