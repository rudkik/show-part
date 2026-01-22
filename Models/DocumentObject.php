<?php

namespace App\Models;

use App\Jobs\DocumentObjectAssignmentChange;
use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $id
 * @property integer $document_id
 * @property integer $owner_id
 * @property integer $company_id
 * @property integer $state
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Company $company
 * @property Document $document
 * @property User $owner
 * @property DocumentObjectValue[] $objectValues
 * @property DocumentObjectStateHistory[] $stateHistories
 * @property [] $values
 */
class DocumentObject extends Model
{
    public const STATE_TEMPLATE = 0;
    public const STATE_PUBLISH = 1;
    public const STATE_CLOSED = 2;

    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    /**
     * @var array
     */
    protected $fillable = ['document_id', 'owner_id', 'company_id', 'state'];

    protected $dates = [ 'created_at', 'updated_at' ];

    public $timestamps = true;

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            $model->owner_id = \auth()->id();
            $company_id = \auth()->user()->latest_company_id ?? \auth()->user()->company_id ?? null;
            if(!empty($company_id)){
                $model->company_id = $company_id;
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
    public function owner()
    {
        return $this->belongsTo('App\Models\User', 'owner_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function objectValues()
    {
        return $this->hasMany('App\Models\DocumentObjectValue', 'object_id')
            ->orderBy('document_object_values.field_id')
            ->orderBy('document_object_values.idx');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function stateHistories()
    {
        return $this->hasMany('App\Models\DocumentObjectStateHistory', 'object_id')
            ->orderBy('document_object_state_histories.created_at', 'desc');
    }

    public function values()
    {
        return $this->objectValues->mapToGroups(function ($item, $key) {
            return [$item['field_id'] => $item['value']];
        })->toArray();
    }

    public function getFieldStringValues(DocumentField $field){
        $values = $this->values();
        switch ($field->type){
            case DocumentField::TYPE_TEXT:
                return htmlentities($values[$field->id][0] ?? '');
                break;
            case DocumentField::TYPE_RADIO:
            case DocumentField::TYPE_CHECKBOX:
            case DocumentField::TYPE_DROPDOWN:
            case DocumentField::TYPE_SELECT2:
                return DocumentFieldVariant::query()
                    ->where('field_id', $field->id)
                    ->whereIn('id', $values[$field->id] ?? [])
                    ->pluck('title')->map(function ($item, $key){
                        return '<span class="badge badge-secondary m-1">'.$item.'</span>';
                    })->implode('');
                break;
            case DocumentField::TYPE_TEXTAREA:
                $value = $values[$field->id][0] ?? '';
                return htmlentities(mb_strlen( $value ) > 200 ? mb_substr($value, 0, 200) . ' ...' : $value);
        }
        return '';
    }

    public function getStateValue(){
        $state = '';
        switch ($this->state){
            case self::STATE_TEMPLATE:
                $state = '<span class="badge badge-pill badge-secondary">Черновик</span>';
                break;
            case self::STATE_PUBLISH:
                $state = '<span class="badge badge-pill badge-success">На согласовании</span>';
                break;
            case self::STATE_CLOSED:
                $state = '<span class="badge badge-pill badge-primary">Закрыт</span>';
                break;
        }
        return $state;
    }

    public function refreshStates($state, $assignment_stage = null, $assignment_type = DocumentAssignment::TYPE_APPROVED){
        if($this->state === self::STATE_PUBLISH) {
            DocumentObjectStateHistory::create([
                'object_id' => $this->id,
                'state' => $state,
                'assignment_stage' => $assignment_stage,
                'manager_id' => auth()->user()->id
            ]);

            DocumentObjectAssignmentChange::dispatch($this->id, $assignment_stage, $assignment_type);
        }
    }

}
