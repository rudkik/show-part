<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $object_id
 * @property integer $field_id
 * @property integer $idx
 * @property string $value
 * @property DocumentField $field
 * @property DocumentObject $object
 */
class DocumentObjectValue extends Model
{
    public $incrementing = false;

    protected $primaryKey = ['object_id', 'field_id', 'idx'];

    /**
     * @var array
     */
    protected $fillable = ['object_id', 'field_id', 'idx', 'value'];

    public $timestamps = false;

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function field()
    {
        return $this->belongsTo('App\Models\DocumentField', 'field_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function object()
    {
        return $this->belongsTo('App\Models\DocumentObject', 'object_id');
    }
}
