<?php

namespace App\Http\Controllers;

use App\Jobs\LeanerCertificateAdd;
use App\Jobs\LeanerScoreAdd;
use App\Models\Company;
use App\Models\Course;
use App\Models\GameBadge;
use App\Models\GameLeanerScore;
use App\Models\GameScore;
use App\Models\KnowledgeBaseMaterial;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectCertificate;
use App\Models\ProjectLeaner;
use App\Models\ProjectLeanerCertificate;
use App\Models\ProjectLeanerCourseAnswer;
use App\Models\ProjectLeanerSheetStatus;
use App\Models\ProjectLeanerTestTimer;
use App\Models\ProjectRating;
use App\Models\ProjectSheet;
use App\Models\Test;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use mikehaertl\pdftk\Pdf;

class FrontController extends Controller
{
    public function home(){
        $user = \Auth::user();
        $user_total_scores = $user->total_scores() ?? 0;

        $badges = GameBadge::query()
            ->where('company_id', $user->latest_company_id)
            ->where('score', '<=', $user_total_scores)
            ->orderBy('score', 'asc')
            ->get();

        $project_certificates = ProjectLeanerCertificate::query()
            ->with(['projectCertificate', 'projectCertificate.project', 'projectCertificate.certificate'])
            ->where('leaner_id', $user->id)
            ->orderBy('created_at', 'asc')
            ->get();

        $active_projects = ProjectLeaner::query()
            ->with(['project', 'project.company'])
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->where('leaner_id', '=', \Auth::id() ?? 0)
            //->whereIn('project_leaners.state', [ProjectLeaner::STATE_NEW, ProjectLeaner::STATE_MAIL_SENT, ProjectLeaner::STATE_START])
            ->where(function($model){
                $model->where('projects.valid_before', '>=', Carbon::now())
                    ->whereNull('projects.valid_before', 'or');
            })
            ->orderBy('projects.updated_at', 'desc')
            ->limit(4)
            ->get();

        $leanersRatings = GameLeanerScore::query()
            ->with('leaner')
            ->where('company_id', $user->latest_company_id)
            ->select(['leaner_id', \DB::raw('SUM(score) as leaner_score')])
            ->groupBy('leaner_id')
            ->orderBy('leaner_score', 'DESC')
            ->get();

        $leaners_ratings = [];
        foreach ($leanersRatings as $idx=>$rating){
            if(
                (!empty($leanersRatings[$idx+2]) && $leanersRatings[$idx+2]->leaner_id === $user->id) ||
                (!empty($leanersRatings[$idx+1]) && $leanersRatings[$idx+1]->leaner_id === $user->id) ||
                $leanersRatings[$idx]->leaner_id === $user->id ||
                (!empty($leaners_ratings) && count($leaners_ratings)<5)
            ){
                $leaners_ratings[] = [
                    'idx' => $idx+1,
                    'name' => $leanersRatings[$idx]->leaner->name,
                    'scores' => $leanersRatings[$idx]->leaner_score,
                    'current' => $leanersRatings[$idx]->leaner_id === $user->id
                ];
            }
        }

        $latest_scores = GameLeanerScore::query()
            ->where('leaner_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        $last_knowledge_materials = KnowledgeBaseMaterial::query()
            ->where('company_id', $user->latest_company_id)
            ->orderBy('created_at', 'desc')
            ->limit(4)
            ->get();

        return view('home', compact('user', 'user_total_scores', 'badges', 'project_certificates', 'active_projects', 'badges', 'leaners_ratings', 'latest_scores', 'last_knowledge_materials'));
    }

    public function company_page(string $slug){
        if(!\Auth::guard('front')->check()){
            return redirect()->route('company.login', ['slug' => $slug]);
        }
        $user = \Auth::user();
        $company = Company::query()->where('slug', $slug)->firstOrFail();
        $projects = ProjectLeaner::query()
            ->leftJoin('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->where('projects.company_id', $company->id)
            ->where('project_leaners.leaner_id', $user->id)
            ->count();
        if($projects>0){
            return redirect()->route('front.home');
        }
        abort(404);
    }

    public function profile(){
        $user = \Auth::user();
        $user_total_scores = $user->total_scores() ?? 0;

        $badges = GameBadge::query()
            ->where('company_id', $user->latest_company_id)
            ->where('score', '<=', $user_total_scores)
            ->orderBy('score', 'asc')
            ->get();

        $project_certificates = ProjectLeanerCertificate::query()
            ->with(['projectCertificate', 'projectCertificate.project', 'projectCertificate.certificate'])
            ->where('leaner_id', $user->id)
            ->orderBy('created_at', 'asc')
            ->get();

        return view('profile', compact('user', 'user_total_scores', 'badges', 'project_certificates'));
    }

    public function upload_profile_photo(Request $request){
        $user = \Auth::user();
        if($request->post('remove', 0)){
            if($user->removeAvatar()){
                return redirect()->back()->with([
                    'message'    => 'Фото профиля было успешно удалено',
                    'alert-type' => 'success',
                ]);
            }
        }else{
            if ($request->hasFile('image')) {
                if (!empty($user->image) && \Storage::disk(config('voyager.storage.disk'))->exists($user->avatar)) {
                    if (\Storage::disk(config('voyager.storage.disk'))->delete($user->avatar)) {
                        $avatar = '';
                    }
                }
                $file = $request->file('image');

                $filename = \Str::random(20).'.'.$file->getClientOriginalExtension();

                $file->storeAs(
                    'leaners' . DIRECTORY_SEPARATOR,
                    $filename,
                    config('voyager.storage.disk', 'public')
                );

                $avatar = 'leaners' . DIRECTORY_SEPARATOR . $filename;
                $user->avatar = $avatar;
                if($user->update(['avatar' => $avatar])){
                    return redirect()->back()->with([
                        'message'    => 'Фото профиля было успешно обновлено',
                        'alert-type' => 'success',
                    ]);
                }
            }
        }
        return redirect()->back()->with([
            'message'    => 'Возникла ошибка при обновлении фото профиля',
            'alert-type' => 'error',
        ]);
    }

    public function update_profile(Request $request){
        $validator = Validator::make($request->all(), [
            'name'     => 'required | string ',
            'email'    => 'required | email | unique:leaners,email,' . (\Auth::id() ?? 0),
            'phone'    => 'required | string | unique:leaners,phone,' . (\Auth::id() ?? 0),
        ], [
            'email.unique' => 'Данный Email уже используется другим пользователем',
            'phone.unique' => 'Данный Телефон уже используется другим пользователем',
        ]);

        // check validation for password match
        if(isset($request->password)){
            $validator = Validator::make($request->all(), [
                'password' => ['required', 'confirmed', Password::defaults()],
            ]);
        }

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)->withInput()
                ->withFragment('settings');
        }

        try{
            $user = \Auth::user();

            $update = $user->update([
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
            ]);

            if(isset($request->password)){
                $update = $user->update([
                    'password' => Hash::make($request->password)
                ]);
            }

            return redirect()->back()->with([
                'message'    => __('User information updated succesfully!'),
                'alert-type' => 'success',
            ])->withFragment('settings');
        }catch (\Exception $e) {
            return redirect()->back()->with([
                'message'    => $e->getMessage(),
                'alert-type' => 'error',
            ])->withFragment('settings');
        }
    }

    public function events_calendar(){
        return view('events_calendar');
    }

    public function events_calendar_list(Request $request){
        $start = $request->post('start', '');
        $end = $request->post('end', '');

        $events = [];

        $sheets = ProjectSheet::query()
            ->select([
                //'project_sheets.id',
                //'project_sheets.project_id',
                DB::raw('CONCAT(projects.name, " (", project_sheets.title, ")") as title'),
                DB::raw('STR_TO_DATE(JSON_EXTRACT(project_sheets.data, \'$.date_end\'), \'"%d.%m.%Y %H:%i"\') as end'),
                DB::raw('STR_TO_DATE(JSON_EXTRACT(project_sheets.data, \'$.date_start\'), \'"%d.%m.%Y %H:%i"\') as start'),
                DB::raw('REPLACE(JSON_EXTRACT(project_sheets.data, \'$.meet_url\'), \'"\', \'\') as url')
            ])
            ->join('projects', 'projects.id', '=', 'project_sheets.project_id')
            ->leftJoin('project_leaners', 'project_leaners.project_id', '=', 'projects.id')
            ->where('project_sheets.type', ProjectSheet::TYPE_GOOGLE_MEET)
            ->where('project_leaners.leaner_id', \auth()->user()->id);

        if(!empty($start)){
            $sheets->having('end', '>=', $start);
        }
        if(!empty($end)){
            $sheets->having('start', '<=', $end);
        }

        $events = $sheets->get()->toArray();


        return response()->json($events);
    }

    public function events_calendar_month_list(Request $request){
        $month = $request->post('month', date('m'));
        $year = $request->post('year', date('Y'));

        $events = [];

        $sheets = ProjectSheet::query()
            ->select([
                //'project_sheets.id',
                //'project_sheets.project_id',
                DB::raw('CONCAT(projects.name, " (", project_sheets.title, ")") as name'),
                DB::raw('STR_TO_DATE(JSON_EXTRACT(project_sheets.data, \'$.date_end\'), \'"%d.%m.%Y %H:%i"\') as end'),
                DB::raw('STR_TO_DATE(JSON_EXTRACT(project_sheets.data, \'$.date_start\'), \'"%d.%m.%Y %H:%i"\') as start'),
                DB::raw('REPLACE(JSON_EXTRACT(project_sheets.data, \'$.meet_url\'), \'"\', \'\') as url')
            ])
            ->join('projects', 'projects.id', '=', 'project_sheets.project_id')
            ->leftJoin('project_leaners', 'project_leaners.project_id', '=', 'projects.id')
            ->where('project_sheets.type', ProjectSheet::TYPE_GOOGLE_MEET)
            ->where('project_leaners.leaner_id', \auth()->user()->id);

        $sheets->having('end', '>=', date($year.'-'.$month.'-01'));
        $sheets->having('start', '<=', date($year.'-'.$month.'-t'));


        $events = $sheets->get()->toArray();


        return response()->json($events);
    }

    public function company_rating(){
        return view('rating_index');
    }

    public function company_rating_data(Request $request){
        $user = \Auth::user();

        $badges = GameBadge::query()
            ->where('company_id', $user->latest_company_id)
            ->where('active', 1)
            ->orderBy('score', 'asc')
            ->pluck('score', 'id');

        $query = Leaner::query()
            ->leftJoin('game_leaner_scores', 'game_leaner_scores.leaner_id', '=', 'leaners.id')
            ->where('leaners.latest_company_id', $user->latest_company_id)
            ->select(['leaners.*', \DB::raw('SUM(game_leaner_scores.score) as leaner_score')])
            ->groupBy('leaners.id');
        return datatables()->of($query)
            ->setRowId('{{$id}}')
            ->addColumn('badges', function($data) use ($badges){
                $leaner_score = $data->leaner_score;
                return $badges->filter(static function($value, $key) use ($leaner_score){
                    return $value<=$leaner_score;
                })->count();
            }, 'leaner_score')
            ->addColumn('avatar', function($user){
                if($user->avatar && \Storage::disk(config('voyager.storage.disk'))->exists($user->avatar)){
                    return \Storage::disk(config('voyager.storage.disk'))->url($user->avatar);
                }
                return '';
            }, 'avatar')
            ->filter(function ($query) {
                if (request()->has('search') && !empty(request('search')['value'])) {
                    $query->where(function ($query) {
                        return $query->where('name', 'like', "%" . request('search')['value'] . "%")
                            ->where('email', 'like', "%" . request('search')['value'] . "%", 'OR');
                    });
                }
            })
            ->toJson();
    }

    public function scores(){
        return view('scores_index');
    }

    public function scores_data(Request $request){
        $user = \Auth::user();

        $query = GameLeanerScore::query()
            ->where('leaner_id', auth()->id())
            ->get();

        return datatables()->of($query)
            ->setRowId('{{$id}}')
            ->addColumn('created_at_formatted', function(GameLeanerScore $model){
                return $model->created_at?->format('d.m.Y H:i:s');
            }, 'created_at')
            ->addColumn('descr', function(GameLeanerScore $model){
                return $model->getDescr();
            }, 'type')
            ->rawColumns(['descr'])
            ->toJson();
    }
}
