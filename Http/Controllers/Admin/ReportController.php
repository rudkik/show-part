<?php

namespace App\Http\Controllers\Admin;

use App\Events\CreatedLeaner;
use App\Imports\ProjectLeanersImport;
use App\Jobs\GoogleMeetEventDelete;
use App\Jobs\GoogleMeetEventUpdate;
use App\Models\Certificate;
use App\Models\CompanyDivision;
use App\Models\Course;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectCertificate;
use App\Models\ProjectFolder;
use App\Models\ProjectLeaner;
use App\Models\ProjectRating;
use App\Models\ProjectSheet;
use Faker\Core\Number;
use GuzzleHttp\Promise\Create;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Intervention\Image\Constraint;
use Intervention\Image\Facades\Image as InterventionImage;
use Maatwebsite\Excel\Excel;
use TCG\Voyager\Facades\Voyager;
use TCG\Voyager\Http\Controllers\Controller;
use TCG\Voyager\Http\Controllers\VoyagerMediaController as BaseVoyagerMediaController;
use Exception;

class ReportController extends Controller
{
    /**
     * Get the guard to be used during authentication.
     *
     * @return \Illuminate\Contracts\Auth\StatefulGuard
     */
    protected function guard()
    {
        return Auth::guard(app('VoyagerGuard'));
    }

    public function users(Request $request)
    {
        // Check permission
        $this->authorize('browse_reportusers');

        $company_id = Auth::user()->company_id ?? 0;

        $counts = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->where('projects.company_id', \auth()->user()->company_id);

        $totals = $counts->select(['project_leaners.project_id', DB::raw('COUNT(DISTINCT project_leaners.leaner_id) as users')])
            ->groupBy('project_leaners.project_id')
            ->pluck('users', 'project_id')->all();

        $byStates = $counts->select(['project_leaners.project_id', 'project_leaners.state', DB::raw('COUNT(DISTINCT project_leaners.leaner_id) as users')])
            ->groupBy(['project_leaners.project_id', 'project_leaners.state'])
            ->get()->toArray();
        $byStatesData = [];
        foreach ($byStates as $data){
            if(empty($byStatesData[$data['project_id']])){ $byStatesData[$data['project_id']] = []; }
            $byStatesData[$data['project_id']][$data['state']] = $data['users'];
        }

        $totalsData = [
            'finished' => 0,
            'started' => 0,
            'not_started' => 0,
            'expired' => 0,
            'total' => 0,
            'edu' => 0,
        ];
        foreach ($totals as $project_id=>$total_users){
            if(!empty($byStatesData[$project_id])){
                if(!empty($byStatesData[$project_id][ProjectLeaner::STATE_FINISH]) && $byStatesData[$project_id][ProjectLeaner::STATE_FINISH] === $total_users){
                    $totalsData['finished']++;
                }elseif(!empty($byStatesData[$project_id][ProjectLeaner::STATE_EXPIRED])){
                    $totalsData['expired']++;
                }elseif(!empty($byStatesData[$project_id][ProjectLeaner::STATE_START])){
                    $totalsData['started']++;
                }else{
                    $totalsData['not_started']++;
                }
            }
            $totalsData['total']++;
        }
        $totalsData['edu'] = !empty($totalsData['total']) ? round($totalsData['finished'] / $totalsData['total'] * 100, 1) : 0;

        return Voyager::view('admin.report.users', compact('company_id', 'totalsData'));
    }

    public function users_table_data(Request $request){
        $this->authorize('browse_reportusers');

        $company_id = \auth()->user()->company_id;

        $totalProjects = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->select(['project_leaners.leaner_id', DB::raw('COUNT(DISTINCT project_leaners.project_id) as total_projects_count')])
            ->where('projects.company_id', $company_id)
            ->groupBy('project_leaners.leaner_id');
        $finishedProjects = ProjectLeaner::query()
            ->select(['project_leaners.leaner_id', DB::raw('COUNT(DISTINCT project_leaners.project_id) as finished_projects_count')])
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->where('state', ProjectLeaner::STATE_FINISH)
            ->where('projects.company_id', $company_id)
            ->groupBy('project_leaners.leaner_id');
        $startedProjects = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->select(['project_leaners.leaner_id', DB::raw('COUNT(DISTINCT project_leaners.project_id) as started_projects_count')])
            ->where('state', ProjectLeaner::STATE_START)
            ->where('projects.company_id', $company_id)
            ->groupBy('project_leaners.leaner_id');
        $expiredProjects = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->select(['project_leaners.leaner_id', DB::raw('COUNT(DISTINCT project_leaners.project_id) as expired_projects_count')])
            ->where('state', ProjectLeaner::STATE_EXPIRED)
            ->where('projects.company_id', $company_id)
            ->groupBy('project_leaners.leaner_id');
        $notStartedProjects = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->select(['project_leaners.leaner_id', DB::raw('COUNT(DISTINCT project_leaners.project_id) as not_started_projects_count')])
            ->whereNotIn('state', [ProjectLeaner::STATE_START, ProjectLeaner::STATE_FINISH, ProjectLeaner::STATE_EXPIRED])
            ->where('projects.company_id', $company_id)
            ->groupBy('project_leaners.leaner_id');

        $query = Leaner::query()
            ->leftJoin('company_positions', 'company_positions.id', '=', 'leaners.position_id')
            ->leftJoin('company_divisions', 'company_divisions.id', '=', 'company_positions.division_id')
            ->joinSub($totalProjects, 'total_projects', 'leaners.id', '=', 'total_projects.leaner_id', 'left')
            ->joinSub($finishedProjects, 'finished_projects', 'leaners.id', '=', 'finished_projects.leaner_id', 'left')
            ->joinSub($startedProjects, 'started_projects', 'leaners.id', '=', 'started_projects.leaner_id', 'left')
            ->joinSub($expiredProjects, 'expired_projects', 'leaners.id', '=', 'expired_projects.leaner_id', 'left')
            ->joinSub($notStartedProjects, 'not_started_projects', 'leaners.id', '=', 'not_started_projects.leaner_id', 'left')
            ->where('leaners.latest_company_id', $company_id)
            ->groupBy(['leaners.id'])
            ->select(['leaners.id',
                'leaners.name as leaner_name',
                'company_divisions.name as division_name',
                DB::raw('IFNULL(total_projects.total_projects_count, 0) as total_projects_count'),
                DB::raw('IFNULL(finished_projects.finished_projects_count, 0) as finished_projects_count'),
                DB::raw('IFNULL(started_projects.started_projects_count, 0) as started_projects_count'),
                DB::raw('IFNULL(expired_projects.expired_projects_count, 0) as expired_projects_count'),
                DB::raw('IFNULL(not_started_projects.not_started_projects_count, 0) as not_started_projects_count'),
                DB::raw('IF(total_projects.total_projects_count>0 AND finished_projects.finished_projects_count>0, ROUND(finished_projects.finished_projects_count / total_projects.total_projects_count * 100, 0), 0) as edu_percents'),
            ]);

        return datatables()->of($query)->toJson();
    }

    public function companies(Request $request)
    {
        // Check permission
        $this->authorize('browse_reportcompanies');

        $company_id = Auth::user()->company_id ?? 0;

        $counts = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->where('projects.company_id', \auth()->user()->company_id);

        $totals = $counts->select(['project_leaners.project_id', DB::raw('COUNT(DISTINCT project_leaners.leaner_id) as users')])
            ->groupBy('project_leaners.project_id')
            ->pluck('users', 'project_id')->all();

        $byStates = $counts->select(['project_leaners.project_id', 'project_leaners.state', DB::raw('COUNT(DISTINCT project_leaners.leaner_id) as users')])
            ->groupBy(['project_leaners.project_id', 'project_leaners.state'])
            ->get()->toArray();
        $byStatesData = [];
        foreach ($byStates as $data){
            if(empty($byStatesData[$data['project_id']])){ $byStatesData[$data['project_id']] = []; }
            $byStatesData[$data['project_id']][$data['state']] = $data['users'];
        }

        $totalsData = [
            'finished' => 0,
            'started' => 0,
            'not_started' => 0,
            'expired' => 0,
            'total' => 0,
            'edu' => 0,
        ];
        foreach ($totals as $project_id=>$total_users){
            if(!empty($byStatesData[$project_id])){
                if(!empty($byStatesData[$project_id][ProjectLeaner::STATE_FINISH]) && $byStatesData[$project_id][ProjectLeaner::STATE_FINISH] === $total_users){
                    $totalsData['finished']++;
                }elseif(!empty($byStatesData[$project_id][ProjectLeaner::STATE_EXPIRED])){
                    $totalsData['expired']++;
                }elseif(!empty($byStatesData[$project_id][ProjectLeaner::STATE_START])){
                    $totalsData['started']++;
                }else{
                    $totalsData['not_started']++;
                }
            }
            $totalsData['total']++;
        }
        $totalsData['edu'] = !empty($totalsData['total']) ? round($totalsData['finished'] / $totalsData['total'] * 100, 1) : 0;

        return Voyager::view('admin.report.companies', compact('company_id', 'totalsData'));
    }

    public function companies_table_data(Request $request){
        $this->authorize('browse_reportcompanies');

        $company_id = \auth()->user()->company_id;

        $totalProjects = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->join('leaners', 'leaners.id', '=', 'project_leaners.leaner_id')
            ->join('company_positions', 'company_positions.id', '=', 'leaners.position_id')
            ->select(['company_positions.division_id', DB::raw('COUNT(project_leaners.leaner_id) as total_projects_count')])
            ->where('projects.company_id', $company_id)
            ->groupBy('company_positions.division_id');
        $finishedProjects = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->join('leaners', 'leaners.id', '=', 'project_leaners.leaner_id')
            ->join('company_positions', 'company_positions.id', '=', 'leaners.position_id')
            ->select(['company_positions.division_id', DB::raw('COUNT(project_leaners.project_id) as finished_projects_count')])
            ->where('state', ProjectLeaner::STATE_FINISH)
            ->where('projects.company_id', $company_id)
            ->groupBy('company_positions.division_id');
        $startedProjects = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->join('leaners', 'leaners.id', '=', 'project_leaners.leaner_id')
            ->join('company_positions', 'company_positions.id', '=', 'leaners.position_id')
            ->select(['company_positions.division_id', DB::raw('COUNT(project_leaners.project_id) as started_projects_count')])
            ->where('state', ProjectLeaner::STATE_START)
            ->where('projects.company_id', $company_id)
            ->groupBy('company_positions.division_id');
        $expiredProjects = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->join('leaners', 'leaners.id', '=', 'project_leaners.leaner_id')
            ->join('company_positions', 'company_positions.id', '=', 'leaners.position_id')
            ->select(['company_positions.division_id', DB::raw('COUNT(project_leaners.project_id) as expired_projects_count')])
            ->where('state', ProjectLeaner::STATE_EXPIRED)
            ->where('projects.company_id', $company_id)
            ->groupBy('company_positions.division_id');
        $notStartedProjects = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->join('leaners', 'leaners.id', '=', 'project_leaners.leaner_id')
            ->join('company_positions', 'company_positions.id', '=', 'leaners.position_id')
            ->select(['company_positions.division_id', DB::raw('COUNT(project_leaners.project_id) as not_started_projects_count')])
            ->whereNotIn('state', [ProjectLeaner::STATE_START, ProjectLeaner::STATE_FINISH, ProjectLeaner::STATE_EXPIRED])
            ->where('projects.company_id', $company_id)
            ->groupBy('company_positions.division_id');

        $query = CompanyDivision::query()
            ->leftJoin('company_positions', 'company_positions.division_id', '=', 'company_divisions.id')
            ->leftJoin('leaners', 'leaners.position_id', '=', 'company_positions.id')
            ->joinSub($totalProjects, 'total_projects', 'company_divisions.id', '=', 'total_projects.division_id', 'left')
            ->joinSub($finishedProjects, 'finished_projects', 'company_divisions.id', '=', 'finished_projects.division_id', 'left')
            ->joinSub($startedProjects, 'started_projects', 'company_divisions.id', '=', 'started_projects.division_id', 'left')
            ->joinSub($expiredProjects, 'expired_projects', 'company_divisions.id', '=', 'expired_projects.division_id', 'left')
            ->joinSub($notStartedProjects, 'not_started_projects', 'company_divisions.id', '=', 'not_started_projects.division_id', 'left')
            ->where('leaners.latest_company_id', $company_id)
            ->groupBy(['company_divisions.id'])
            ->select(['company_divisions.id',
                'company_divisions.name as division_name',
                DB::raw('COUNT(DISTINCT leaners.id) as total_leaners_count'),
                DB::raw('IFNULL(total_projects.total_projects_count, 0) as total_projects_count'),
                DB::raw('IFNULL(finished_projects.finished_projects_count, 0) as finished_projects_count'),
                DB::raw('IFNULL(started_projects.started_projects_count, 0) as started_projects_count'),
                DB::raw('IFNULL(expired_projects.expired_projects_count, 0) as expired_projects_count'),
                DB::raw('IFNULL(not_started_projects.not_started_projects_count, 0) as not_started_projects_count'),
                DB::raw('IF(total_projects.total_projects_count>0 AND finished_projects.finished_projects_count>0, ROUND(finished_projects.finished_projects_count / total_projects.total_projects_count * 100, 0), 0) as edu_percents'),
            ]);

        return datatables()->of($query)->toJson();
    }

    public function projects(Request $request)
    {
        // Check permission
        $this->authorize('browse_reportprojects');

        $company_id = Auth::user()->company_id ?? 0;

        $counts = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->where('projects.company_id', \auth()->user()->company_id);

        $totals = $counts->select(['project_leaners.project_id', DB::raw('COUNT(DISTINCT project_leaners.leaner_id) as users')])
            ->groupBy('project_leaners.project_id')
            ->pluck('users', 'project_id')->all();

        $byStates = $counts->select(['project_leaners.project_id', 'project_leaners.state', DB::raw('COUNT(DISTINCT project_leaners.leaner_id) as users')])
            ->groupBy(['project_leaners.project_id', 'project_leaners.state'])
            ->get()->toArray();
        $byStatesData = [];
        foreach ($byStates as $data){
            if(empty($byStatesData[$data['project_id']])){ $byStatesData[$data['project_id']] = []; }
            $byStatesData[$data['project_id']][$data['state']] = $data['users'];
        }

        $totalsData = [
            'finished' => 0,
            'started' => 0,
            'not_started' => 0,
            'expired' => 0,
            'total' => 0,
            'edu' => 0,
        ];
        foreach ($totals as $project_id=>$total_users){
            if(!empty($byStatesData[$project_id])){
                if(!empty($byStatesData[$project_id][ProjectLeaner::STATE_FINISH]) && $byStatesData[$project_id][ProjectLeaner::STATE_FINISH] === $total_users){
                    $totalsData['finished']++;
                }elseif(!empty($byStatesData[$project_id][ProjectLeaner::STATE_EXPIRED])){
                    $totalsData['expired']++;
                }elseif(!empty($byStatesData[$project_id][ProjectLeaner::STATE_START])){
                    $totalsData['started']++;
                }else{
                    $totalsData['not_started']++;
                }
            }
            $totalsData['total']++;
        }
        $totalsData['edu'] = !empty($totalsData['total']) ? round($totalsData['finished'] / $totalsData['total'] * 100, 1) : 0;

        return Voyager::view('admin.report.projects', compact('company_id', 'totalsData'));
    }

    public function projects_table_data(Request $request){
        $this->authorize('browse_reportprojects');

        $company_id = \auth()->user()->company_id;

        $totalLeaners = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->select(['project_leaners.project_id', DB::raw('COUNT(DISTINCT project_leaners.leaner_id) as total_leaners_count')])
            ->where('projects.company_id', $company_id)
            ->groupBy('project_leaners.project_id');
        $finishedLeaners = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->select(['project_leaners.project_id', DB::raw('COUNT(DISTINCT project_leaners.leaner_id) as finished_leaners_count')])
            ->where('state', ProjectLeaner::STATE_FINISH)
            ->where('projects.company_id', $company_id)
            ->groupBy('project_leaners.project_id');
        $startedLeaners = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->select(['project_leaners.project_id', DB::raw('COUNT(DISTINCT project_leaners.leaner_id) as started_leaners_count')])
            ->where('state', ProjectLeaner::STATE_START)
            ->where('projects.company_id', $company_id)
            ->groupBy('project_leaners.project_id');
        $expiredLeaners = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->select(['project_leaners.project_id', DB::raw('COUNT(DISTINCT project_leaners.leaner_id) as expired_leaners_count')])
            ->where('state', ProjectLeaner::STATE_EXPIRED)
            ->where('projects.company_id', $company_id)
            ->groupBy('project_leaners.project_id');
        $notStartedLeaners = ProjectLeaner::query()
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->select(['project_leaners.project_id', DB::raw('COUNT(DISTINCT project_leaners.leaner_id) as not_started_leaners_count')])
            ->whereNotIn('state', [ProjectLeaner::STATE_START, ProjectLeaner::STATE_FINISH, ProjectLeaner::STATE_EXPIRED])
            ->where('projects.company_id', $company_id)
            ->groupBy('project_leaners.project_id');

        $query = Project::query()
            ->leftJoin('project_leaners', 'project_leaners.project_id', '=', 'projects.id')
            ->leftJoin('leaners', 'leaners.id', '=', 'project_leaners.leaner_id')
            ->joinSub($totalLeaners, 'total_leaners', 'projects.id', '=', 'total_leaners.project_id', 'left')
            ->joinSub($finishedLeaners, 'finished_leaners', 'projects.id', '=', 'finished_leaners.project_id', 'left')
            ->joinSub($startedLeaners, 'started_leaners', 'projects.id', '=', 'started_leaners.project_id', 'left')
            ->joinSub($expiredLeaners, 'expired_leaners', 'projects.id', '=', 'expired_leaners.project_id', 'left')
            ->joinSub($notStartedLeaners, 'not_started_leaners', 'projects.id', '=', 'not_started_leaners.project_id', 'left')
            ->where('leaners.latest_company_id', $company_id)
            ->groupBy('projects.id')
            ->select(['projects.id',
                'projects.name as project_name',
                //DB::raw('COUNT(DISTINCT project_leaners.leaner_id) as total_leaners_count'),
                DB::raw('IFNULL(total_leaners.total_leaners_count, 0) as total_leaners_count'),
                DB::raw('IFNULL(finished_leaners.finished_leaners_count, 0) as finished_leaners_count'),
                DB::raw('IFNULL(started_leaners.started_leaners_count, 0) as started_leaners_count'),
                DB::raw('IFNULL(expired_leaners.expired_leaners_count, 0) as expired_leaners_count'),
                DB::raw('IFNULL(not_started_leaners.not_started_leaners_count, 0) as not_started_leaners_count'),
                DB::raw('IF(total_leaners.total_leaners_count>0 AND finished_leaners.finished_leaners_count>0, ROUND(finished_leaners.finished_leaners_count / total_leaners.total_leaners_count * 100, 0), 0) as edu_percents'),
            ]);

        return datatables()->of($query)->toJson();
    }

    public function courses(Request $request)
    {
        // Check permission
        $this->authorize('browse_reportcourses');

        $company_id = Auth::user()->company_id ?? 0;

        $sheets = ProjectSheet::query()
            ->join('projects', 'projects.id', '=', 'project_sheets.project_id')
            ->leftJoin('project_leaners', 'project_leaners.project_id', '=', 'project_sheets.project_id')
            ->leftJoin('project_leaner_sheet_statuses', function (JoinClause $leftJoin) {
                $leftJoin->on('project_leaner_sheet_statuses.sheet_id', '=', 'project_sheets.id')
                    ->on('project_leaner_sheet_statuses.leaner_id','=', 'project_leaners.leaner_id');
            })
            ->where('project_sheets.type', ProjectSheet::TYPE_COURSE)
            ->where('projects.company_id', \auth()->user()->company_id)
            ->select(['project_sheets.id', 'project_leaners.leaner_id', 'project_leaners.state', 'project_leaner_sheet_statuses.started', 'project_leaner_sheet_statuses.finished'])
            //->groupBy('project_leaners.project_id')
            ->get()->toArray();

        $totalsData = [
            'finished' => 0,
            'started' => 0,
            'not_started' => 0,
            'expired' => 0,
            'total' => 0,
            'edu' => 0,
        ];

        foreach ($sheets as $sheet){
            if(!empty($sheet['finished'])){
                $totalsData['finished']++;
            }elseif(!empty($sheet['started'])){
                $totalsData['started']++;
            }elseif($sheet['state'] == ProjectLeaner::STATE_EXPIRED){
                $totalsData['expired']++;
            }else{
                $totalsData['not_started']++;
            }
            $totalsData['total']++;
        }

        $totalsData['edu'] = !empty($totalsData['total']) ? round($totalsData['finished'] / $totalsData['total'] * 100, 1) : 0;

        return Voyager::view('admin.report.courses', compact('company_id', 'totalsData'));
    }

    public function courses_table_data(Request $request){
        $this->authorize('browse_reportcourses');

        $company_id = \auth()->user()->company_id;

        $totalLeaners = ProjectSheet::query()
            ->join('projects', 'projects.id', '=', 'project_sheets.project_id')
            ->leftJoin('project_leaners', 'project_leaners.project_id', '=', 'project_sheets.project_id')
            ->select(['project_sheets.course_id', DB::raw('COUNT(DISTINCT project_leaners.leaner_id) as total_leaners_count')])
            ->where('projects.company_id', $company_id)
            ->where('project_sheets.type', ProjectSheet::TYPE_COURSE)
            ->groupBy('project_sheets.course_id');
        $finishedLeaners = ProjectSheet::query()
            ->join('projects', 'projects.id', '=', 'project_sheets.project_id')
            ->leftJoin('project_leaner_sheet_statuses', 'project_leaner_sheet_statuses.sheet_id', '=', 'project_sheets.id')
            ->select(['project_sheets.course_id', DB::raw('COUNT(DISTINCT project_leaner_sheet_statuses.leaner_id) as finished_leaners_count')])
            ->whereNotNull('project_leaner_sheet_statuses.finished')
            ->where('projects.company_id', $company_id)
            ->groupBy('project_sheets.course_id');
        $startedLeaners = ProjectSheet::query()
            ->join('projects', 'projects.id', '=', 'project_sheets.project_id')
            ->leftJoin('project_leaner_sheet_statuses', 'project_leaner_sheet_statuses.sheet_id', '=', 'project_sheets.id')
            ->select(['project_sheets.course_id', DB::raw('COUNT(DISTINCT project_leaner_sheet_statuses.leaner_id) as started_leaners_count')])
            ->whereNull('project_leaner_sheet_statuses.finished')
            ->whereNotNull('project_leaner_sheet_statuses.started')
            ->where('projects.company_id', $company_id)
            ->groupBy('project_sheets.course_id');
        $expiredLeaners = ProjectSheet::query()
            ->join('projects', 'projects.id', '=', 'project_sheets.project_id')
            ->leftJoin('project_leaners', 'project_leaners.project_id', '=', 'project_sheets.project_id')
            ->leftJoin('project_leaner_sheet_statuses', function (JoinClause $leftJoin) {
                $leftJoin->on('project_leaner_sheet_statuses.sheet_id', '=', 'project_sheets.id')
                    ->on('project_leaner_sheet_statuses.leaner_id','=', 'project_leaners.leaner_id');
            })
            ->select(['project_sheets.course_id', DB::raw('COUNT(DISTINCT project_leaner_sheet_statuses.leaner_id) as expired_leaners_count')])
            ->whereNull('project_leaner_sheet_statuses.finished')
            ->whereNull('project_leaner_sheet_statuses.started')
            ->where('projects.company_id', $company_id)
            ->where('project_leaners.state', ProjectLeaner::STATE_EXPIRED)
            ->groupBy('project_sheets.course_id');
        $notStartedLeaners = ProjectSheet::query()
            ->join('projects', 'projects.id', '=', 'project_sheets.project_id')
            ->leftJoin('project_leaners', 'project_leaners.project_id', '=', 'project_sheets.project_id')
            ->leftJoin('project_leaner_sheet_statuses', function (JoinClause $leftJoin) {
                $leftJoin->on('project_leaner_sheet_statuses.sheet_id', '=', 'project_sheets.id')
                    ->on('project_leaner_sheet_statuses.leaner_id','=', 'project_leaners.leaner_id');
            })
            ->select(['project_sheets.course_id', DB::raw('COUNT(DISTINCT project_leaner_sheet_statuses.leaner_id) as not_started_leaners_count')])
            ->whereNull('project_leaner_sheet_statuses.finished')
            ->whereNull('project_leaner_sheet_statuses.started')
            ->where('projects.company_id', $company_id)
            ->where('project_leaners.state', '<>', ProjectLeaner::STATE_EXPIRED)
            ->groupBy('project_sheets.course_id');

        $query = Course::query()
            ->leftJoin('project_sheets', 'project_sheets.course_id', '=', 'courses.id')
            ->leftJoin('project_leaners', 'project_leaners.project_id', '=', 'project_sheets.project_id')
            ->leftJoin('project_leaner_sheet_statuses', function (JoinClause $leftJoin) {
                $leftJoin->on('project_leaner_sheet_statuses.sheet_id', '=', 'project_sheets.id')
                    ->on('project_leaner_sheet_statuses.leaner_id','=', 'project_leaners.leaner_id');
            })
            ->joinSub($totalLeaners, 'total_leaners', 'courses.id', '=', 'total_leaners.course_id', 'left')
            ->joinSub($finishedLeaners, 'finished_leaners', 'courses.id', '=', 'finished_leaners.course_id', 'left')
            ->joinSub($startedLeaners, 'started_leaners', 'courses.id', '=', 'started_leaners.course_id', 'left')
            ->joinSub($expiredLeaners, 'expired_leaners', 'courses.id', '=', 'expired_leaners.course_id', 'left')
            ->joinSub($notStartedLeaners, 'not_started_leaners', 'courses.id', '=', 'not_started_leaners.course_id', 'left')
            ->where('courses.company_id', $company_id)
            ->where('project_sheets.type', ProjectSheet::TYPE_COURSE)
            ->groupBy(['courses.id'])
            ->select(['courses.id',
                'courses.name as course_name',
                DB::raw('IFNULL(total_leaners.total_leaners_count, 0) as total_leaners_count'),
                DB::raw('IFNULL(finished_leaners.finished_leaners_count, 0) as finished_leaners_count'),
                DB::raw('IFNULL(started_leaners.started_leaners_count, 0) as started_leaners_count'),
                DB::raw('IFNULL(expired_leaners.expired_leaners_count, 0) as expired_leaners_count'),
                DB::raw('IFNULL(not_started_leaners.not_started_leaners_count, 0) as not_started_leaners_count'),
                DB::raw('IF(total_leaners.total_leaners_count>0 AND finished_leaners.finished_leaners_count>0, ROUND(finished_leaners.finished_leaners_count / total_leaners.total_leaners_count * 100, 0), 0) as edu_percents'),
            ]);

        return datatables()->of($query)->toJson();
    }
}
