<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use TCG\Voyager\Traits\Translatable;

/**
 * @property integer $id
 * @property integer $question_id
 * @property string $text
 * @property boolean $right_answer
 * @property integer $order
 * @property string $deleted_at
 * @property string $created_at
 * @property string $updated_at
 * @property TestQuestion $question
 */
class TestQuestionVariant extends Model
{
    use Translatable, SoftDeletes;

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
    protected $fillable = ['question_id', 'text', 'right_answer', 'order', 'deleted_at', 'created_at', 'updated_at'];

    public $translatable = ['text'];

    protected $dates = ['created_at', 'updated_at', 'deleted_at'];

    protected static function boot()
    {
        parent::boot();
        static::saving(function(TestQuestionVariant $variant) {
            if($variant->right_answer){
                DB::table('test_question_variants')
                    ->leftJoin('test_questions', 'test_questions.id', '=', 'test_question_variants.question_id')
                    ->where('test_question_variants.question_id', '=', $variant->question_id)
                    ->where('test_questions.type', TestQuestion::TYPE_RADIO)
                    ->update(['test_question_variants.right_answer' => 0]);
            }
        });
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function question()
    {
        return $this->belongsTo('App\Models\TestQuestion', 'question_id');
    }
}
