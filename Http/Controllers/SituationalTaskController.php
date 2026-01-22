<?php

namespace App\Http\Controllers;

use App\Jobs\LeanerScoreAdd;
use App\Jobs\SituationalTaskFinish;
use App\Models\GameScore;
use App\Models\ProjectLeaner;
use App\Models\ProjectLeanerSheetStatus;
use App\Models\ProjectLeanerSituationalTask;
use App\Models\ProjectLeanerSituationalTaskReview;
use App\Models\ProjectLeanerTestAnswer;
use App\Models\ProjectLeanerTestTimer;
use App\Models\ProjectSheet;
use App\Models\Test;
use Carbon\Carbon;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SituationalTaskController extends Controller
{
    public function index(Request $request, ProjectSheet $sheet){
        $projectLeaner = ProjectLeaner::query()
            ->with(['project', 'project.sheets'])
            ->where('leaner_id', '=', \Auth::id() ?? 0)
            ->where('project_id', '=', $sheet->project_id)
            ->firstOrFail();

        if($projectLeaner->state === ProjectLeaner::STATE_NEW || $projectLeaner->state === ProjectLeaner::STATE_MAIL_SENT){
            $projectLeaner->state = ProjectLeaner::STATE_START;
            $projectLeaner->save();
        }

        if($projectLeaner->state === ProjectLeaner::STATE_FINISH){
            return redirect()->route('front.projects');
        }

        $situationalTask = ProjectLeanerSituationalTask::query()
            ->where('project_id', $projectLeaner->project_id)
            ->where('leaner_id', $projectLeaner->leaner_id)
            ->where('sheet_id', $sheet->id)
            ->first();

        if(empty($situationalTask)){
            $situationalTask = new ProjectLeanerSituationalTask();
            $situationalTask->project()->associate($projectLeaner->project);
            $situationalTask->leaner()->associate($projectLeaner->leaner);
            $situationalTask->sheet()->associate($sheet);
        }
        if($request->get('start', false)){
            if(!empty($situationalTask) && empty($situationalTask->started)){
                $situationalTask->start();

                $sheetStatus = $sheet->sheetStatus ?? null;
                if(!empty($sheet)){
                    if(empty($sheetStatus)){
                        $sheetStatus = new ProjectLeanerSheetStatus();
                        $sheetStatus->leaner()->associate(auth()->user());
                        $sheetStatus->sheet()->associate($sheet);
                    }
                    $sheetStatus->started = Carbon::now();
                    $sheetStatus->save();
                }
            }
        }

        $timer_time = 0;
        $leaves_time = 0;

        if(!empty($situationalTask->started)){
            if(empty($situationalTask->finished)){
                $timer_time = !empty($sheet->data['time']) && $sheet->data['time'] !== '00:00:00' ? (strtotime($sheet->data['time']) - strtotime("today")) : 0;
                if($timer_time > 0){
                    $leaves_time = $timer_time - $situationalTask->started->diffInSeconds();
                    if($leaves_time <= 0){
                        $situationalTask->finish();
                        //LeanerScoreAdd::dispatch($sheet, auth()->user(), GameScore::TYPE_PASS_TEST);
                    }
                }
            }
        }

        $sheets = array_column($sheet->project->sheets->toArray(), 'id');
        $sheet_idx = array_search($sheet->id, $sheets);

        if(!empty($situationalTask->finished)){
            return redirect()->route('front.project.show', ['id' => $sheet->project_id, 'sheet_idx' => $sheet_idx]);
        }

        return view('situational-task.index', compact('projectLeaner', 'sheet', 'sheet_idx', 'situationalTask', 'timer_time', 'leaves_time'));
    }

    public function answer(Request $request, ProjectLeanerSituationalTask $situationalTask){
        $validated = $request->validate([
            'text' => 'required',
        ]);
        $leaner = auth()->user();

        if($situationalTask->leaner_id == $leaner->id){
            if(empty($situationalTask->started)){ $situationalTask->started = Carbon::now(); }
            $situationalTask->answer = $request->text;
            $situationalTask->finished = Carbon::now();
            if($situationalTask->save()){
                SituationalTaskFinish::dispatch($situationalTask);
                return redirect()->route('front.situational-task.index', ['sheet' => $situationalTask->sheet_id]);
            }
        }

        return redirect()->back()->withInput()->with([
            'message'    => 'Возникла ошибка при сохранении ответа',
            'alert-type' => 'error',
        ]);
    }

    public function reviews(Request $request, ProjectLeanerSituationalTask $situationalTask){
        $leaner = auth()->user();
        if($situationalTask->leaner_id !== $leaner->id){
            return redirect()->back();
        }

        $sheets = array_column($situationalTask->project->sheets->toArray(), 'id');
        $sheet_idx = array_search($situationalTask->sheet_id, $sheets);

        $reviews = ProjectLeanerSituationalTaskReview::query()
            ->with(['situationalTask', 'situationalTask.leaner'])
            ->select(['project_leaner_situational_task_reviews.*'])
            ->join('project_leaner_situational_tasks', function (JoinClause $join) use($situationalTask) {
                $join->on('project_leaner_situational_task_reviews.answer_id', '=', 'project_leaner_situational_tasks.id')
                    ->on('project_leaner_situational_tasks.sheet_id','=', \DB::raw($situationalTask->sheet_id))
                    ->on('project_leaner_situational_tasks.project_id','=', \DB::raw($situationalTask->project_id));
            })
            ->where('project_leaner_situational_task_reviews.leaner_id', $leaner->id)
            ->get();

        $rating_length = $situationalTask->sheet->data['rating_length'] ?? 5;

        return view('situational-task.reviews', compact('situationalTask', 'sheet_idx', 'reviews', 'rating_length'));
    }

    public function review(Request $request, int $answer_id){
        $user = auth()->user();

        $review = ProjectLeanerSituationalTaskReview::query()
            ->where('answer_id', $answer_id)
            ->where('leaner_id', $user->id)
            ->firstOrFail();

        $situationalTask = ProjectLeanerSituationalTask::query()
            ->where('project_id', $review->situationalTask->project_id)
            ->where('sheet_id', $review->situationalTask->sheet_id)
            ->where('leaner_id', $user->id)
            ->firstOrFail();

        $sheets = array_column($situationalTask->project->sheets->toArray(), 'id');
        $sheet_idx = array_search($situationalTask->sheet_id, $sheets);

        $rating_length = $situationalTask->sheet->data['rating_length'] ?? 5;

        return view('situational-task.review', compact('review', 'situationalTask', 'sheet_idx', 'rating_length'));
    }

    public function save_review(Request $request, int $answer_id){
        $validator = Validator::make($request->all(), [
            'rating' => ['required'],
            'descr' => ['required'],
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withInput()->withErrors($validator);
        }

        $user = auth()->user();

        $review = ProjectLeanerSituationalTaskReview::query()
            ->where('answer_id', $answer_id)
            ->where('leaner_id', $user->id)
            ->firstOrFail();

        $situationalTask = ProjectLeanerSituationalTask::query()
            ->where('project_id', $review->situationalTask->project_id)
            ->where('sheet_id', $review->situationalTask->sheet_id)
            ->where('leaner_id', $user->id)
            ->firstOrFail();

        $review->rating = $request->post('rating');
        $review->descr = $request->post('descr');

        if($review->save()){

            $sheet = $situationalTask->sheet ?? null;
            $evaluations_count = (int)($sheet->data['evaluations_count'] ?? 0);
            $reviews_count = $situationalTask->myReviews()
                ->whereNotNull('project_leaner_situational_task_reviews.rating')
                ->count();
            if($evaluations_count===0 || $evaluations_count<=$reviews_count){
                $sheetStatus = ProjectLeanerSheetStatus::query()
                    ->where('leaner_id', $user->id)
                    ->where('sheet_id', $situationalTask->sheet_id)
                    ->first();
                if(!empty($sheetStatus) && empty($sheetStatus->finished)){
                    $sheetStatus->finished = Carbon::now();
                    $sheetStatus->save();
                }
            }

            return redirect()->route('front.situational-task.reviews', $situationalTask->id)->with([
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
