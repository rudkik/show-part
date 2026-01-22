<?php

namespace App\VoyagerWidgets;

use App\Models\Test;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use TCG\Voyager\Widgets\BaseDimmer;

class TestDimmer extends BaseDimmer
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
        $query = Test::query();
        if(!auth()->user()->hasRole('admin')){
            $query->where('tests.company_id', auth()->user()->company_id ?? 0);
        }
        $count = $query->distinct()->count('id');
        $string = trans_choice('dimmer.test', $count);

        return view('voyager::dimmer', array_merge($this->config, [
            'icon'   => 'voyager-list',
            'title'  => "{$count} {$string}",
            'text'   => __('dimmer.test_text', ['count' => $count, 'string' => Str::lower($string)]),
            'button' => [
                'text' => __('dimmer.test_link_text'),
                'link' => route('voyager.tests.index'),
            ],
            'image' => voyager_asset('images/widget-backgrounds/03.jpg'),
        ]));
    }

    /**
     * Determine if the widget should be displayed.
     *
     * @return bool
     */
    public function shouldBeDisplayed()
    {
        return Auth::user()->can('browse', app(Test::class));
    }
}
