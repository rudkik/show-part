<?php

namespace App\Http\Controllers\Admin;

use App\Models\Company;
use App\Models\GameBadge;
use App\Models\GameScore;
use Session;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use MonstreX\VoyagerExtension\Controllers\VoyagerExtensionBaseController;
use TCG\Voyager\Events\BreadDataAdded;
use TCG\Voyager\Facades\Voyager;

class GameScoreController extends VoyagerBaseController
{
    /**
     * Modified Voyager Index v1.5.1 (to use filters)
     * @param Request $request
     * @return mixed
     * @throws \Illuminate\Auth\Access\AuthorizationException
     */
    public function index(Request $request)
    {
        // Check permission
        $this->authorize('browse', app('App\Models\GameBadge'));

        $isProjectManager = \auth()->user()->hasRole('projectManager');
        $companies = [];
        $company_id = $request->get('company_id', \auth()->user()->company_id);

        if($isProjectManager){
            $company_id = \auth()->user()->company_id;
        }else{
            $companies = Company::query()->where('active', '=', 1)->pluck('name', 'id')->toArray();
        }

        $scores = GameScore::query()
            ->where('company_id', $company_id)
            ->pluck('score', 'type')->toArray();

        $scoreTypes = GameScore::getTypes();

        return view('voyager::game-score.edit', compact('scores', 'scoreTypes', 'company_id', 'companies'));
    }

    public function update(Request $request, $company_id){
        $score = $request->get('score', []);

        $scores = GameScore::query()
            ->where('company_id', $company_id)
            ->pluck('score', 'type')
            ->toArray();

        foreach ($score as $type=>$val){
            if(empty($scores[$type]) || $scores[$type] != $val){
                $new_score = GameScore::query()->firstOrNew(['company_id' => $company_id, 'type' => $type]);
                $new_score->score = $val;
                $new_score->save();
            }
        }

        return redirect()->back()->with([
            'message'    => __('voyager::generic.successfully_updated'),
            'alert-type' => 'success',
        ]);
    }
}
