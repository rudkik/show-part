<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use TCG\Voyager\Traits\Translatable;

/**
 * @property integer $id
 * @property integer $document_id
 * @property integer $document_assignment_id
 * @property string $name
 * @property integer $type
 * @property mixed $positions
 * @property mixed $data
 * @property string $created_at
 * @property string $updated_at
 * @property DocumentAssignment $assignment
 * @property Document $document
 * @property DocumentField[] $fields
 */
class DocumentAssignment extends Model
{
    use Translatable;

    public const TYPE_APPROVED = 0;
    public const TYPE_REJECTED = 1;

    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    /**
     * @var array
     */
    protected $fillable = ['document_id', 'document_assignment_id', 'name', 'type', 'positions', 'data'];

    protected $dates = [ 'created_at', 'updated_at' ];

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
        static::saving(function ($model) {
            if(empty($model->document_assignment_id)){
                $model->type = self::TYPE_APPROVED;
            }
        });
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function assignment()
    {
        return $this->belongsTo('App\Models\DocumentAssignment');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function document()
    {
        return $this->belongsTo('App\Models\Document');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function fields()
    {
        return $this->hasMany('App\Models\DocumentField');
    }

    public static function getTypes(){
        return [
            self::TYPE_APPROVED => 'Подтверждение',
            self::TYPE_REJECTED => 'Отклонение',
        ];
    }
}
