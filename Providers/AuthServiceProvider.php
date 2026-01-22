<?php

namespace App\Providers;

use App\Http\Controllers\Admin\ProjectController;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        Gate::define('browse_projects', function ($user) { return $user->hasPermission('browse_projects'); });
        Gate::define('edit_projects', function ($user) { return $user->hasPermission('edit_projects'); });
        Gate::define('browse_company-settings', function ($user) { return $user->hasPermission('browse_company-settings'); });
        Gate::define('edit_tests', function ($user) { return $user->hasPermission('edit_tests'); });

        Gate::define('browse_knowledge-base', function ($user) { return $user->hasPermission('browse_knowledge-base'); });
        Gate::define('edit_knowledge-base', function ($user) { return $user->hasPermission('edit_knowledge-base'); });

        Gate::define('browse_reportusers', function ($user) { return $user->hasPermission('browse_reportusers'); });
        Gate::define('browse_reportcompanies', function ($user) { return $user->hasPermission('browse_reportcompanies'); });
        Gate::define('browse_reportprojects', function ($user) { return $user->hasPermission('browse_reportprojects'); });
        Gate::define('browse_reportcourses', function ($user) { return $user->hasPermission('browse_reportcourses'); });

        Gate::define('browse_documents', function ($user) { return $user->hasPermission('browse_documents'); });
    }
}
