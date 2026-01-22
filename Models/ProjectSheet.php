<?php

namespace App\Models;

use Carbon\Carbon;
use Google\Service\Calendar\ConferenceSolutionKey;
use Illuminate\Database\Eloquent\Model;
use Spatie\GoogleCalendar\Event;
use TCG\Voyager\Traits\Translatable;

/**
 * App\Models\ProjectSheet
 *
 * @property integer $id
 * @property integer $project_id
 * @property integer $type
 * @property string|null $title
 * @property string|null $text
 * @property int|null $course_id
 * @property mixed $data
 * @property integer $order
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Project $project
 * @property Course $course
 * @property ProjectLeanerSheetStatus $sheetStatus
 *
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectSheet newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectSheet newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectSheet query()
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectSheet whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectSheet whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectSheet whereCourseId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectSheet whereText($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectSheet whereOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectSheet whereProjectId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectSheet whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ProjectSheet whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class ProjectSheet extends Model
{
    use Translatable;

    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'integer';

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = true;

    /**
     * @var array
     */
    protected $fillable = ['project_id', 'course_id', 'type', 'title', 'text', 'data', 'order'];

    public $translatable = ['title', 'text'];

    protected $dates = ['created_at', 'updated_at'];

    protected $casts = ['data' => 'array'];

    public const TYPE_TEXT = 0;
    public const TYPE_COURSE = 1;
    public const TYPE_TEST = 2;
    public const TYPE_FILE = 3;
    public const TYPE_GOOGLE_MEET = 4;
    public const TYPE_VIDEO = 5;
    public const TYPE_SITUATIONAL_TASK = 6;
    public const TYPE_GOOGLE_VIDEO = 7;

    protected static function boot()
    {
        parent::boot();
        /*self::saving(function (ProjectSheet $sheet) {
            if($sheet->type == self::TYPE_GOOGLE_MEET){

            }
        });*/
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function sheetStatus()
    {
        return $this->hasOne(ProjectLeanerSheetStatus::class, 'sheet_id', 'id')
            ->where('project_leaner_sheet_statuses.leaner_id', auth()->id());
    }

    public function test()
    {
        return !empty($this->data['test']) ? Test::query()->where('id', $this->data['test'])->first() : null;
    }

    public static function getTypesOptions(){
        return [
            self::TYPE_TEXT => __('project.sheet_type_text'),
            self::TYPE_COURSE => __('project.sheet_type_course'),
            self::TYPE_TEST => 'Тест',
            self::TYPE_FILE => 'Файл',
            self::TYPE_GOOGLE_MEET => 'Google Meet',
            self::TYPE_VIDEO => 'Видео',
            self::TYPE_SITUATIONAL_TASK => 'Ситуационная задача',
            self::TYPE_GOOGLE_VIDEO => 'Видео с Google Drive',
        ];
    }

    public static function getFileViewerOptions(){
        return [
            0 => 'Google viewer',
            1 => 'File Viewer',
            2 => 'PDF viewer',
        ];
    }

    public function typeName(){
        $types = self::getTypesOptions();
        return $types[$this->type] ?? '';
    }

    public function getSheetTitle(){
        return match ($this->type) {
            self::TYPE_TEXT, self::TYPE_FILE, self::TYPE_GOOGLE_MEET, self::TYPE_VIDEO, self::TYPE_GOOGLE_VIDEO, self::TYPE_SITUATIONAL_TASK => $this->title,
            self::TYPE_COURSE => $this->course?->name ?? '',
            self::TYPE_TEST => $this->test()?->name ?? '',
            default => '',
        };
    }
}
