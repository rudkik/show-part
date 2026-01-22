<?php

namespace App\Listeners;

use App\Events\CreatedLeaner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendEmailNewLeanerNotification
{
    /**
     * Handle the event.
     *
     * @param  \App\Events\CreatedLeaner  $event
     * @return void
     */
    public function handle(CreatedLeaner $event)
    {
        $event->leaner->sendEmailCreatedNotification();
    }
}
