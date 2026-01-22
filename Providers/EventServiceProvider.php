<?php

namespace App\Providers;

use App\Events\CreatedUser;
use App\Listeners\BreadDataAddedNotification;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;
use App\Events\CreatedLeaner;
use App\Events\RegisteredLeaner;
use App\Listeners\SendEmailNewLeanerNotification;
use TCG\Voyager\Events\BreadDataAdded;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        BreadDataAdded::class => [
            BreadDataAddedNotification::class,
        ],
        CreatedLeaner::class => [
            SendEmailNewLeanerNotification::class,
        ],
        RegisteredLeaner::class => [
            SendEmailVerificationNotification::class,
        ],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        //
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     *
     * @return bool
     */
    public function shouldDiscoverEvents()
    {
        return false;
    }
}
