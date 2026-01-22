<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $id
 * @property integer $object_id
 * @property integer $assignment_stage
 * @property boolean $state
 * @property mixed $data
 * @property integer $manager_id
 * @property string $created_at
 * @property DocumentAssignment $assignment
 * @property DocumentObject $object
 * @property Leaner $manager
 */
class DocumentObjectStateHistory extends Model
{
    public const STATE_SEND = 0;
    public const STATE_APPROVED = 1;
    public const STATE_REJECTED = 2;
    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    /**
     * @var array
     */
    protected $fillable = ['object_id', 'assignment_stage', 'state', 'data', 'manager_id'];

    protected $dates = [ 'created_at' ];

    public $timestamps = true;

    const UPDATED_AT = null;

    protected $casts = [
        'data' => 'array',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function assignment()
    {
        return $this->belongsTo('App\Models\DocumentAssignment', 'assignment_stage');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function object()
    {
        return $this->belongsTo('App\Models\DocumentObject', 'object_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function manager()
    {
        return $this->belongsTo('App\Models\Leaner', 'manager_id');
    }
}
