<?php

namespace App\FormFields;

use TCG\Voyager\FormFields\AbstractHandler;

class CompanyPositionFormField extends AbstractHandler
{
    protected $codename = 'company_position';

    public function createContent($row, $dataType, $dataTypeContent, $options)
    {
        return view('admin.formfields.company_position', [
            'row'             => $row,
            'options'         => $options,
            'dataType'        => $dataType,
            'dataTypeContent' => $dataTypeContent,
        ]);
    }
}
