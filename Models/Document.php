<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use TCG\Voyager\Traits\Translatable;

/**
 * @property integer $id
 * @property int $owner_id
 * @property int $company_id
 * @property string $slug
 * @property string $name
 * @property mixed $positions
 * @property mixed $data
 * @property string $deleted_at
 * @property string $created_at
 * @property string $updated_at
 *
 * @property User $owner
 * @property Company $company
 * @property DocumentField[] $fields
 * @property DocumentAssignment[] $assignments
 */
class Document extends Model
{
    use SoftDeletes;
    use Translatable;

    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    /**
     * @var array
     */
    protected $fillable = ['slug', 'name', 'positions', 'data', 'owner_id', 'company_id'];

    protected $dates = [ 'created_at', 'deleted_at', 'updated_at' ];

    public $timestamps = true;

    protected $casts = [
        'positions' => 'array',
        'data' => 'array',
    ];

    public $translatable = [
        'name',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            $model->owner_id = \auth()->id();
            if(empty($model->company_id)){
                $model->company_id = \auth()->user()->company_id ?? null;
            }
        });
        static::saving(function ($model) {
            if(empty($model->slug)){
                $model->slug = \Str::slug($model->name);
            }
        });
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function fields()
    {
        return $this->hasMany('App\Models\DocumentField')->orderBy('document_fields.order');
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
    public function owner()
    {
        return $this->belongsTo('App\Models\User', 'owner_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function assignments()
    {
        return $this->hasMany('App\Models\DocumentAssignment');
    }
}
