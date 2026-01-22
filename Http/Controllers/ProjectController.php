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
use App\Models\ProjectLeanerSituationalTask;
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

class ProjectController extends Controller
{
    public function list(){
        $projects = ProjectLeaner::query()
            ->with(['project', 'project.company'])
            ->join('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->where('leaner_id', '=', auth()->id() ?? 0)
            ->orderBy('projects.updated_at', 'desc');
        $search_text = \request()->get('search', '');
        if($search_text){
            $project_ids = Project::whereTranslation('name', 'LIKE', '%'.$search_text.'%')->pluck('id')->toArray();
            $projects->whereIn('project_leaners.project_id', $project_ids);
        }
        $projects = $projects->get();

        return view('projects', compact('projects', 'search_text'));
    }

    /*public function get_project_info($id){
        $project = ProjectLeaner::query()
            ->with(['project', 'project.company', 'rating'])
            ->where('leaner_id', '=', auth()->id() ?? 0)
            ->where('project_id', '=', $id)
            ->firstOrFail();
        $res = $project->toArray();
        if($res && $res['project']){
            if($res['project']['valid_before']){
                if($project->project->valid_before->lt(Carbon::now())){
                    $res['state'] = ProjectLeaner::STATE_EXPIRED;
                }
                $res['project']['valid_before'] = $project->project->valid_before->format('d.m.Y');
            }
            if($res['project']['image']){
                $res['project']['image'] = \Voyager::image($project?->project?->image);
            }
            if(!empty($res['rating'])){
                unset($res['rating']['project_id']);
                unset($res['rating']['leaner_id']);
            }
            $res['total_rating'] = round(ProjectRating::query()->where('project_id', $id)->average('rating'), 1);

            $res['btn_text'] = ($res['state'] === ProjectLeaner::STATE_START ? __('front.continue_project') : __('front.start_project'));
            $res['context'] = '';
            if(!empty($res['project']) && $res['project']['type'] === Project::TYPE_COURSE){
                $sheets = ProjectSheet::query()
                    ->where('project_id', $res['project_id'])
                    ->orderBy('order', 'asc')
                    ->orderBy('id', 'asc')
                    ->get();
                $res['context'] = view('project.context', ['sheets' => $sheets, 'current_idx' => -1, 'last_sheet_idx' => count($sheets)-1])->render();
            }
        }
        return $res;
    }*/

    public function show_project_info($id, $tab='context'){
        $project = ProjectLeaner::query()
            ->with(['project', 'project.sheets', 'rating'])
            ->where('leaner_id', '=', auth()->id() ?? 0)
            ->where('project_id', '=', $id)
            ->firstOrFail();

        $tabs = [
            'context' => 'Содержание',
            'about' => 'О курсе',
            'reviews' => 'Отзывы',
        ];

        if(!empty($project->certificates)){
            $tabs['certificates'] = 'Сертификаты';
        }

        $courseProject = $project->project->type === Project::TYPE_COURSE;

        $average_rating = round(ProjectRating::query()->where('project_id', $id)->average('rating'), 1);

        $total_sheets = count($project->project->sheets);
        $passed_sheets = \App\Models\ProjectLeanerSheetStatus::query()
            ->leftJoin('project_sheets', 'project_sheets.id', '=', 'project_leaner_sheet_statuses.sheet_id')
            ->where('project_leaner_sheet_statuses.leaner_id', $project->leaner_id)
            ->where('project_sheets.project_id', $project->project_id)
            ->where('project_leaner_sheet_statuses.finished', '>', 0)
            ->count();
        $progress = $total_sheets > 0 ? round($passed_sheets / $total_sheets * 100) : 0;

        $perPage = \request()->get('perPage', 15);
        $reviews = [];
        if($tab === 'reviews'){
            $reviews = ProjectRating::query()
                ->with(['leaner'])
                ->where('project_id', $project->project_id)
                ->orderBy('project_ratings.created_at', 'DESC')
                ->paginate($perPage);
        }

        return view('project.info', compact('project', 'tabs', 'tab', 'courseProject', 'average_rating', 'total_sheets', 'passed_sheets', 'progress', 'perPage', 'reviews'));
    }

    public function show_project_sheet($id, int $sheet_idx){
        $project = ProjectLeaner::query()
            ->with(['project', 'project.sheets'])
            ->where('leaner_id', '=', auth()->id() ?? 0)
            ->where('project_id', '=', $id)
            ->firstOrFail();

        if($project->state === ProjectLeaner::STATE_NEW || $project->state === ProjectLeaner::STATE_MAIL_SENT){
            $project->state = ProjectLeaner::STATE_START;
            /*if(\request()->get('finish', false)){
                $project->state = ProjectLeaner::STATE_FINISH;
            }*/
            $project->save();
        }

        /*if($project->state === ProjectLeaner::STATE_FINISH){
            return redirect()->route('front.projects');
        }*/

        $sheet = $project->project->sheets[$sheet_idx] ?? null;
        if(empty($sheet)){
            return redirect()->route('front.project.info', ['id' => $id]);
        }

        $testTimer = null;
        if($sheet && $sheet->type === ProjectSheet::TYPE_TEST){
            if($sheet->data['test']){
                $testTimer = ProjectLeanerTestTimer::query()
                    ->where('project_id', $project->project_id)
                    ->where('leaner_id', $project->leaner_id)
                    ->where('test_id', (int) $sheet->data['test'])
                    ->orderByDesc('iteration')
                    ->first();
                if(empty($testTimer->finished)){
                    return redirect()->route('front.test.index', ['sheet' => $sheet->id]);
                }
            }
        }

        $situationalTask = null;
        if($sheet && $sheet->type === ProjectSheet::TYPE_SITUATIONAL_TASK){
            $situationalTask = ProjectLeanerSituationalTask::query()
                ->where('project_id', $project->project_id)
                ->where('leaner_id', $project->leaner_id)
                ->where('sheet_id', $sheet->id)
                ->first();
            if(empty($situationalTask->finished)){
                return redirect()->route('front.situational-task.index', ['sheet' => $sheet->id]);
            }
        }

        $sheetStatus = $sheet->sheetStatus ?? null;
        if(!empty($sheet) && empty($sheetStatus)){
            $sheetStatus = new ProjectLeanerSheetStatus();
            $sheetStatus->leaner()->associate(auth()->user());
            $sheetStatus->sheet()->associate($sheet);
            $sheetStatus->started = Carbon::now();
            $sheetStatus->save();
        }

        if(!empty($sheetStatus) && empty($sheetStatus->finished)){
            if($sheet->type === ProjectSheet::TYPE_TEXT ||
                $sheet->type === ProjectSheet::TYPE_FILE ||
                $sheet->type === ProjectSheet::TYPE_VIDEO ||
                $sheet->type === ProjectSheet::TYPE_GOOGLE_MEET ||
                (!empty($testTimer) && !empty($testTimer->finished)) ||
                (!empty($situationalTask) && !empty($situationalTask->finished))
            ){
                if((!empty($testTimer) && !empty($testTimer->finished))){
                    if($testTimer->checkPassed($sheet->data['questions'] ?? 0, $sheet->data['pass_perc'] ?? 0)){
                        $sheetStatus->finished = Carbon::now();
                    }else{
                        $iterations_count = $sheet->data['iterations'] ?? 1;
                        if($testTimer->iteration + 1 >= $iterations_count){
                            $sheetStatus->finished = Carbon::now();
                        }
                    }
                }elseif(!empty($situationalTask)){
                    if(!empty($situationalTask->finished)){
                        $evaluations_count = $sheet->data['evaluations_count'] ?? 0;
                        if($evaluations_count<=0){// || $situationalTask->reviews->count() >= $evaluations_count
                            $sheetStatus->finished = Carbon::now();
                        }
                    }
                }else{
                    $sheetStatus->finished = Carbon::now();
                }
                $sheetStatus->save();
            }
        }

        if(!empty($sheet)){
            if($sheet->type === ProjectSheet::TYPE_FILE){
                LeanerScoreAdd::dispatch($sheet, auth()->user(), GameScore::TYPE_VIEW_FILE);
            }elseif($sheet->type === ProjectSheet::TYPE_GOOGLE_MEET){
                LeanerScoreAdd::dispatch($sheet, auth()->user(), GameScore::TYPE_MEETING);
            }elseif($sheet->type === ProjectSheet::TYPE_VIDEO){
                LeanerScoreAdd::dispatch($sheet, auth()->user(), GameScore::TYPE_VIEW_VIDEO);
            }
        }

        return view('project.view', compact('project', 'sheet_idx', 'sheet', 'sheetStatus', 'testTimer', 'situationalTask'));
    }

    public function save_result_data(Request $request, $project_id, $course_id, $sheet_id){
        if(!empty($request->cmi)){
            $data = $request->cmi;
            $project_leaner = null;
            if(!empty($data['learner_id'])){
                $project_leaner = ProjectLeaner::query()
                    ->where('project_id', '=', $project_id)
                    ->where('leaner_id', '=', $data['learner_id'])
                    ->firstOrFail();
            }
            if(!empty($data['core']) && !empty($data['core']['student_id'])){
                $project_leaner = ProjectLeaner::query()
                    ->where('project_id', '=', $project_id)
                    ->where('leaner_id', '=', $data['core']['student_id'])
                    ->firstOrFail();
            }

            if($project_leaner !== null && (
                !empty($data['score']) ||
                (!empty($data['core']) && !empty($data['core']['score']))
            )){
                $score = $data['score'] ?? $data['core']['score'] ?? [];

                $answer = ProjectLeanerCourseAnswer::query()
                    ->firstOrNew([
                        'project_id' => $project_leaner->project_id,
                        'leaner_id' => $project_leaner->leaner_id,
                        'course_id' => $course_id,
                    ]);
                $answer->answer = $score;
                $answer->save();
            }

            if($project_leaner !== null && (
                (!empty($data['completion_status']) && $data['completion_status']=='completed') ||
                (!empty($data['core']) && !empty($data['core']['lesson_status']) && $data['core']['lesson_status']=='passed')
            )){
                $sheetStatus = ProjectLeanerSheetStatus::query()
                    ->where('leaner_id', $project_leaner->leaner_id)
                    ->where('sheet_id', $sheet_id)
                    ->first();
                if(!empty($sheetStatus) && empty($sheetStatus->finished)){
                    $sheetStatus->finished = Carbon::now();
                    $sheetStatus->save();
                }
                LeanerScoreAdd::dispatch(ProjectSheet::findOrFail($sheet_id), $project_leaner->leaner, GameScore::TYPE_PASS_COURSE);
                LeanerCertificateAdd::dispatch($project_leaner->project, $project_leaner->leaner, ProjectCertificate::EVENT_PASS_COURSE, ['course_id' => $course_id]);
            }
        }
        return ['success' => true];
    }

    public function finish($id){
        $projectLeaner = ProjectLeaner::query()
            ->with(['project', 'project.sheets'])
            ->where('leaner_id', '=', auth()->id() ?? 0)
            ->where('project_id', '=', $id)
            ->firstOrFail();

        if($projectLeaner->state !== ProjectLeaner::STATE_FINISH){
            $projectLeaner->state = ProjectLeaner::STATE_FINISH;
            if($projectLeaner->save()){
                return redirect()->route('front.project.info', ['id' => $id, 'tab' => 'reviews'])->with([
                    'message'    => 'Проект был успешно завершен',
                    'alert-type' => 'success',
                ]);
            }
        }else{
            return redirect()->route('front.project.info', ['id' => $id, 'tab' => 'reviews'])->with([
                'message'    => 'Проект был успешно завершен',
                'alert-type' => 'success',
            ]);
        }
        return redirect()->back()->with([
            'message'    => 'Возникла ошибка',
            'alert-type' => 'error',
        ]);
    }

    public function save_review(Request $request, $id){
        $validator = Validator::make($request->all(), [
            'rating' => ['required'],
            //'descr' => ['text'],
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withInput()->withErrors($validator);
        }

        $projectLeaner = ProjectLeaner::query()
            ->with(['project', 'project.sheets'])
            ->where('leaner_id', '=', auth()->id() ?? 0)
            ->where('project_id', '=', $id)
            ->firstOrFail();

        $rating = $projectLeaner->rating;
        if(empty($projectLeaner->rating)){
            $rating = new ProjectRating([
                'project_id' => $projectLeaner->project_id,
                'leaner_id' => $projectLeaner->leaner_id,
            ]);
        }
        $rating->rating = $request->post('rating');
        $rating->descr = $request->post('descr');

        if($rating->save()){
            return redirect()->route('front.project.info', ['id' => $id, 'tab' => 'reviews'])->with([
                'message'    => 'Ваша оценка была успешно сохранена',
                'alert-type' => 'success',
            ]);
        }

        return redirect()->back()->with([
            'message'    => 'Возникла ошибка',
            'alert-type' => 'error',
        ]);
    }
}
