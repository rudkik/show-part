<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use TCG\Voyager\Traits\Translatable;

/**
 * @property integer $id
 * @property integer $test_id
 * @property boolean $type
 * @property string $text
 * @property integer $order
 * @property string $deleted_at
 * @property string $created_at
 * @property string $updated_at
 * @property Test $test
 * @property TestQuestionVariant[] $variants
 */
class TestQuestion extends Model
{
    use Translatable, SoftDeletes;

    public const TYPE_RADIO = 0;
    public const TYPE_CHECKBOX = 1;
    public const TYPE_TEXT = 2;

    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    public $timestamps = true;

    /**
     * @var array
     */
    protected $fillable = ['test_id', 'type', 'text', 'order', 'deleted_at', 'created_at', 'updated_at'];

    public $translatable = ['text'];

    protected $dates = ['created_at', 'updated_at', 'deleted_at'];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function test()
    {
        return $this->belongsTo('App\Models\Test');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function variants()
    {
        return $this->hasMany('App\Models\TestQuestionVariant', 'question_id');
    }
}
