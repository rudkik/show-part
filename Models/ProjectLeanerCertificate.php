<?php

namespace App\Models;

use App\Notifications\LeanerNewCertificate;
use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $id
 * @property integer $project_certificate_id
 * @property integer $leaner_id
 * @property mixed $data
 * @property string $created_at
 * @property string $updated_at
 * @property Leaner $leaner
 * @property ProjectCertificate $projectCertificate
 */
class ProjectLeanerCertificate extends Model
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
    protected $fillable = ['project_certificate_id', 'leaner_id', 'data'];

    public $timestamps = true;

    protected $dates = ['created_at', 'updated_at'];

    protected $casts = ['data' => 'array'];


    protected static function boot()
    {
        parent::boot();
        self::created(function (ProjectLeanerCertificate $leanerCertificate) {
            $leanerCertificate->leaner->notify(new LeanerNewCertificate($leanerCertificate));
        });
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function leaner()
    {
        return $this->belongsTo('App\Models\Leaner');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function projectCertificate()
    {
        return $this->belongsTo('App\Models\ProjectCertificate');
    }
}
