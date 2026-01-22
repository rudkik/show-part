<?php

namespace App\VoyagerWidgets;

use App\Models\ProjectLeaner;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use TCG\Voyager\Facades\Voyager;
use TCG\Voyager\Widgets\BaseDimmer;
use App\Models\Leaner;

class LeanerDimmer extends BaseDimmer
{
    /**
     * The configuration array.
     *
     * @var array
     */
    protected $config = [];

    /**
     * Treat this method as a controller action.
     * Return view() or other content to display.
     */
    public function run()
    {
        $query = ProjectLeaner::query();
        if(!auth()->user()->hasRole('admin')){
            $query->leftJoin('projects', 'projects.id', '=', 'project_leaners.project_id')
                ->where('projects.company_id', auth()->user()->company_id ?? 0);
        }
        $count = $query->distinct()->count('project_leaners.leaner_id');
        $string = trans_choice('dimmer.leaner', $count);

        return view('voyager::dimmer', array_merge($this->config, [
            'icon'   => 'voyager-group',
            'title'  => "{$count} {$string}",
            'text'   => __('dimmer.leaner_text', ['count' => $count, 'string' => Str::lower($string)]),
            'button' => [
                'text' => __('dimmer.leaner_link_text'),
                'link' => route('voyager.leaners.index'),
            ],
            'image' => voyager_asset('images/widget-backgrounds/01.jpg'),
        ]));
    }

    /**
     * Determine if the widget should be displayed.
     *
     * @return bool
     */
    public function shouldBeDisplayed()
    {
        return Auth::user()->can('browse', app(Leaner::class));
    }
}
