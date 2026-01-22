<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use TCG\Voyager\Traits\Translatable;

/**
 * @property integer $id
 * @property integer $owner_id
 * @property integer $company_id
 * @property string $name
 * @property string $template_file
 * @property string $deleted_at
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Company $company
 * @property User $owner
 */
class Certificate extends Model
{
    use Translatable, SoftDeletes;

    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    /**
     * @var array
     */
    protected $fillable = ['owner_id', 'company_id', 'name', 'template_file'];

    public $timestamps = true;

    public $translatable = ['name'];

    protected $dates = ['created_at', 'updated_at', 'deleted_at'];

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
    public function owner()
    {
        return $this->belongsTo('App\Models\User', 'owner_id');
    }
}
