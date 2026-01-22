<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use TCG\Voyager\Traits\Translatable;

/**
 * @property integer $id
 * @property integer $field_id
 * @property string $title
 * @property string $order
 * @property string $created_at
 * @property string $updated_at
 * @property DocumentField $field
 */
class DocumentFieldVariant extends Model
{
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
    protected $fillable = ['field_id', 'title', 'order'];

    protected $dates = [ 'created_at', 'updated_at' ];

    public $timestamps = true;

    public $translatable = [
        'title',
    ];

    /*protected $casts = [
        'settings' => 'array',
    ];*/


    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function field()
    {
        return $this->belongsTo('App\Models\DocumentField', 'field_id');
    }
}
