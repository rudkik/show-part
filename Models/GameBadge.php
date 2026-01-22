<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use TCG\Voyager\Traits\Translatable;

/**
 * @property integer $id
 * @property integer $company_id
 * @property string $name
 * @property string $image
 * @property int $score
 * @property boolean $active
 * @property string $created_at
 * @property string $updated_at
 * @property Company $company
 */
class GameBadge extends Model
{
    use Translatable;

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
    protected $fillable = ['company_id', 'name', 'image', 'score', 'active'];

    protected $dates = ['created_at', 'updated_at'];

    public $translatable = ['name'];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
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

    public static function createDefaultBadges($company_id){
        $badges = [
            ['name' => 'Белый маг (Гэндальф)', 'image' => '/badges/11.jpg', 'score' => 500],
            ['name' => 'Герой', 'image' => '/badges/8.jpg', 'score' => 200],
            ['name' => 'Джедай', 'image' => '/badges/9.jpg', 'score' => 250],
            ['name' => 'Звезда', 'image' => '/badges/16.jpg', 'score' => 150],
            ['name' => 'Знаток', 'image' => '/badges/2.jpg', 'score' => 50],
            ['name' => 'Новичок', 'image' => '/badges/1.jpg', 'score' => 10],
            ['name' => 'Халк', 'image' => '/badges/6.jpg', 'score' => 700],
            ['name' => 'Эксперт', 'image' => '/badges/3.jpg', 'score' => 100],
        ];

        foreach ($badges as $badge){
            $b = new GameBadge();
            $b->company_id = $company_id;
            $b->name = $badge['name'];
            $b->image = $badge['image'];
            $b->score = $badge['score'];
            $b->save();
        }
    }
}
