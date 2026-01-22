<?php

namespace App\Http\Controllers;

use App\Jobs\LeanerScoreAdd;
use App\Models\GameScore;
use App\Models\ProjectLeaner;
use App\Models\ProjectLeanerSheetStatus;
use App\Models\ProjectLeanerTestAnswer;
use App\Models\ProjectLeanerTestTimer;
use App\Models\ProjectSheet;
use App\Models\Test;
use Carbon\Carbon;
use Illuminate\Http\Request;

class TestController extends Controller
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

        $test = Test::query()->where('id', $sheet->data['test'])->first();

        $testTimer = ProjectLeanerTestTimer::query()
            ->where('project_id', $projectLeaner->project_id)
            ->where('leaner_id', $projectLeaner->leaner_id)
            ->where('test_id', (int) $sheet->data['test'])
            ->orderByDesc('iteration')
            ->first();

        if(empty($testTimer)){
            $testTimer = new ProjectLeanerTestTimer([
                'iteration' => 0
            ]);
            $testTimer->project()->associate($projectLeaner->project);
            $testTimer->leaner()->associate($projectLeaner->leaner);
            $testTimer->test()->associate($test);
        }
        if($request->get('start', false)){

            if(!empty($testTimer) && !empty($testTimer->finished) && !$testTimer->checkPassed($sheet->data['questions'] ?? 0, $sheet->data['pass_perc'] ?? 0)){
                $iterations_count = $sheet->data['iterations'] ?? 1;
                if($testTimer->iteration + 1 < $iterations_count){
                    $testTimer = new ProjectLeanerTestTimer([
                        'iteration' => $testTimer->iteration + 1
                    ]);
                    $testTimer->project()->associate($projectLeaner->project);
                    $testTimer->leaner()->associate($projectLeaner->leaner);
                    $testTimer->test()->associate($test);
                }
            }

            if(!empty($testTimer) && empty($testTimer->started)){
                $testTimer->start();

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
        $max_questions = 0;
        $question_idx = 0;
        $question = null;

        if(!empty($testTimer->started)){
            $max_questions = $test->questions->count();
            if(!empty($sheet->data['questions'])){ $max_questions = min($max_questions, $sheet->data['questions']); }

            if(empty($testTimer->finished)){
                $answers = ProjectLeanerTestAnswer::query()
                    ->where('project_id', $projectLeaner->project_id)
                    ->where('leaner_id', $projectLeaner->leaner_id)
                    ->where('test_id', $test->id)
                    ->where('iteration', $testTimer->iteration)
                    ->groupBy('question_id')
                    ->get('question_id')->toArray();
                //$answers = array_map('intval', $answers);
                $question_idx = count($answers);

                if($question_idx >= $max_questions ){
                    $testTimer->finish();
                    LeanerScoreAdd::dispatch($sheet, auth()->user(), GameScore::TYPE_PASS_TEST);
                }else{
                    $question = $test->questions()
                        ->whereNotIn('test_questions.id', $answers)
                        ->orderByRaw(!empty($sheet->data['random']) && $sheet->data['random'] ? 'RAND()' : 'test_questions.order, test_questions.id')
                        ->first();
                }

                $timer_time = !empty($sheet->data['time']) ? (strtotime($sheet->data['time']) - strtotime("today")) : 0;
                if($timer_time > 0){
                    $leaves_time = $timer_time - $testTimer->started->diffInSeconds();
                    if($leaves_time <= 0){
                        $testTimer->finish();
                        LeanerScoreAdd::dispatch($sheet, auth()->user(), GameScore::TYPE_PASS_TEST);
                    }
                }
            }
        }

        $sheets = array_column($sheet->project->sheets->toArray(), 'id');
        $sheet_idx = array_search($sheet->id, $sheets);

        if(!empty($testTimer->finished)){
            return redirect()->route('front.project.show', ['id' => $sheet->project_id, 'sheet_idx' => $sheet_idx]);
        }

        return view('test.index', compact('projectLeaner', 'sheet', 'sheet_idx', 'testTimer', 'test', 'timer_time', 'leaves_time', 'max_questions', 'question_idx', 'question'));
    }

    public function answer(Request $request, ProjectSheet $sheet){
        $test = Test::query()->where('id', $sheet->data['test'])->first();
        $leaner = auth()->user();

        $testTimer = ProjectLeanerTestTimer::query()
            ->where('project_id', $sheet->project_id)
            ->where('leaner_id', $leaner->id)
            ->where('test_id', (int) $sheet->data['test'])
            ->orderByDesc('iteration')
            ->first();

        if(empty($testTimer)){
            $testTimer = new ProjectLeanerTestTimer([
                'iteration' => 0
            ]);
            $testTimer->project()->associate($sheet->project);
            $testTimer->leaner()->associate($leaner);
            $testTimer->test()->associate($test);
        }

        if(empty($testTimer->started)){
            $testTimer->start();
        }

        $question_id = $request->post('question_id');
        $variant_id = $request->post('variant_id');
        $text = $request->post('text');
        if($question_id && ($variant_id || $text)){
            if(!is_array($variant_id)){ $variant_id = [$variant_id]; }

            foreach ($variant_id as $variant){
                $answer = ProjectLeanerTestAnswer::query()->firstOrNew([
                    'project_id' => $sheet->project_id,
                    'leaner_id' => $leaner->id,
                    'test_id' => $test->id,
                    'question_id' => $question_id,
                    'iteration' => $testTimer->iteration,
                    'variant_id' => $variant,
                ]);
                if(!empty($text)){
                    $answer->extra_data = ['text' => $text];
                }
                $answer->save();
            }
        }
        return redirect()->route('front.test.index', ['sheet' => $sheet->id]);
    }

}
