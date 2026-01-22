<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use TCG\Voyager\Traits\Translatable;

/**
 * @property integer $id
 * @property integer $document_id
 * @property string $slug
 * @property string $title
 * @property boolean $type
 * @property boolean $order
 * @property mixed $settings
 * @property string $created_at
 * @property string $updated_at
 * @property Document $document
 * @property DocumentFieldVariant[] $variants
 * @property DocumentAssignment $assignment
 */
class DocumentField extends Model
{
    use Translatable;

    public const TYPE_TEXT = 0;
    public const TYPE_RADIO = 1;
    public const TYPE_CHECKBOX = 2;
    public const TYPE_DROPDOWN = 3;
    public const TYPE_SELECT2 = 4;
    public const TYPE_TEXTAREA = 5;

    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    /**
     * @var array
     */
    protected $fillable = ['document_id', 'document_assignment_id', 'slug', 'title', 'type', 'order', 'settings'];

    protected $dates = [ 'created_at', 'updated_at' ];

    public $timestamps = true;

    protected $casts = [
        'settings' => 'array',
    ];

    public $translatable = [
        'title',
    ];

    protected static function boot()
    {
        parent::boot();
        static::saving(function ($model) {
            if(empty($model->slug)){
                $model->slug = \Str::slug($model->title);
            }
        });
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function document()
    {
        return $this->belongsTo('App\Models\Document');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function assignment()
    {
        return $this->belongsTo('App\Models\DocumentAssignment', 'document_assignment_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function variants()
    {
        return $this->hasMany('App\Models\DocumentFieldVariant', 'field_id')->orderBy('document_field_variants.order');
    }
}
