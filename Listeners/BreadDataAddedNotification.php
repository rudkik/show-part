<?php

namespace App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use TCG\Voyager\Events\BreadDataAdded;

class BreadDataAddedNotification
{
    /**
     * Handle the event.
     *
     * @param  BreadDataAdded $event
     * @return void
     */
    public function handle(BreadDataAdded $event)
    {
        if($event?->dataType?->name === 'users'){
            $event->data->sendEmailCreatedNotification();
        }
    }
}
