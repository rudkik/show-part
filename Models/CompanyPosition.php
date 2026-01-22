<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $id
 * @property integer $division_id
 * @property string $name
 * @property mixed $data
 * @property integer $order
 * @property string $created_at
 * @property string $updated_at
 * @property CompanyDivision $division
 */
class CompanyPosition extends Model
{
    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    /**
     * @var array
     */
    protected $fillable = ['division_id', 'name', 'data', 'order'];

    public $timestamps = true;

    protected $dates = ['created_at', 'updated_at'];

    protected $casts = ['data' => 'array'];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function division()
    {
        return $this->belongsTo('App\Models\CompanyDivision', 'division_id');
    }
}
