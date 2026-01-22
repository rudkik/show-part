<?php

namespace App\FormFields;

use TCG\Voyager\FormFields\AbstractHandler;

class CourseFormField extends AbstractHandler
{
    protected $codename = 'course';

    public function createContent($row, $dataType, $dataTypeContent, $options)
    {
        return view('admin.formfields.course', [
            'row'             => $row,
            'options'         => $options,
            'dataType'        => $dataType,
            'dataTypeContent' => $dataTypeContent,
            'scorms' => $dataTypeContent->scorms()
        ]);
    }
}
