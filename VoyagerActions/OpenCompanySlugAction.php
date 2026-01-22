<?php

namespace App\VoyagerActions;

use TCG\Voyager\Actions\AbstractAction;

class OpenCompanySlugAction extends AbstractAction
{
    public function getTitle()
    {
        return 'Открыть страницу';
    }

    public function getIcon()
    {
        return 'fas fa-external-link-alt';
    }

    public function getPolicy()
    {
        return 'read';
    }

    public function getAttributes()
    {
        return [
            'class'   => 'btn btn-sm btn-primary pull-right',
            'target' => '_blank'
        ];
    }

    public function getDefaultRoute()
    {
        return route('company.login', ['slug' => $this->data->slug]);
    }

    public function shouldActionDisplayOnRow($row)
    {
        return !empty($this->data->slug);
    }
}
