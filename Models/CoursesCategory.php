<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use TCG\Voyager\Traits\Translatable;

/**
 * App\Models\CoursesCategory
 *
 * @property int $course_id
 * @property int $course_category_id
 * @method static \Illuminate\Database\Eloquent\Builder|CoursesCategory newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|CoursesCategory newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|CoursesCategory query()
 * @method static \Illuminate\Database\Eloquent\Builder|CoursesCategory whereCourseCategoryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CoursesCategory whereCourseId($value)
 * @mixin \Eloquent
 */
class CoursesCategory extends Model
{
    protected $fillable = [
        'course_id',
        'category_id',
    ];

}
