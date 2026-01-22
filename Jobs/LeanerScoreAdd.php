<?php

namespace App\Jobs;

use App\Models\GameLeanerScore;
use App\Models\GameScore;
use App\Models\Leaner;
use App\Models\ProjectLeanerTestTimer;
use App\Models\ProjectSheet;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class LeanerScoreAdd implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $sheet;
    public $leaner;
    public $type;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(ProjectSheet $sheet, Leaner $leaner, $type)
    {
        $this->sheet = $sheet;
        $this->leaner = $leaner;
        $this->type = $type;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $project = $this->sheet->project ?? null;
        $company = $project->company ?? null;
        $scoreVal = 0;

        if($this->type == GameScore::TYPE_PASS_TEST){
            $testTimer = ProjectLeanerTestTimer::query()
                ->where('project_id', $this->sheet->project_id)
                ->where('leaner_id', $this->leaner->id)
                ->where('test_id', (int) $this->sheet->data['test'])
                ->orderByDesc('iteration')
                ->first();

            if(empty($testTimer) || !$testTimer->checkPassed($sheet->data['questions'] ?? 0, $sheet->data['pass_perc'] ?? 0)){
                return;
            }
        }

        if(!empty($company)){
            $scoreVal = GameScore::query()
                    ->where('company_id', $company->id)
                    ->where('type', $this->type)
                    ->value('score') ?? 0;
        }

        $score = GameLeanerScore::query()
            ->where('leaner_id', $this->leaner->id)
            ->where('sheet_id', $this->sheet->id)
            ->count();

        if($score<=0){
            $score = new GameLeanerScore();
            $score->leaner()->associate($this->leaner);
            $score->company()->associate($company);
            $score->project()->associate($project);
            $score->sheet()->associate($this->sheet);
            $score->type = $this->type;
            $score->score = $scoreVal;
            $sheet_name = $this->sheet->getTranslationsOf('title') ?? [];
            if($this->sheet?->type === ProjectSheet::TYPE_COURSE){
                $sheet_name = $this->sheet?->course?->getTranslationsOf('name') ?? [];
            }elseif($this->sheet?->type === ProjectSheet::TYPE_TEST){
                $sheet_name = $this->sheet?->test()?->getTranslationsOf('name') ?? [];
            }
            $score->data = ['name' => $sheet_name];
            $score->save();
        }

        /*switch ($this->type){
            case GameScore::TYPE_VIEW_FILE:
                if($this->sheet->type === ProjectSheet::TYPE_FILE){
                    $score = new GameLeanerScore();
                    $score->leaner()->associate($this->leaner);
                    $score->company()->associate($company);
                    $score->project()->associate($project);
                    $score->type = $this->type;
                    $score->score = $scoreVal;
                    $score->data = ['sheet_id' => $this->sheet->id, 'sheet_name' => $this->sheet->getTranslationsOf('title')];
                    $score->save();
                }
                break;
            case GameScore::TYPE_PASS_TEST:
                if($this->sheet->type === ProjectSheet::TYPE_TEST){
                    $score = new GameLeanerScore();
                    $score->leaner()->associate($this->leaner);
                    $score->company()->associate($company);
                    $score->project()->associate($project);
                    $score->type = $this->type;
                    $score->score = $scoreVal;
                    $score->data = ['sheet_id' => $this->sheet->id, 'sheet_name' => $this->sheet->getTranslationsOf('title')];
                    $score->save();
                }
                break;
            case GameScore::TYPE_PASS_COURSE:
                if($this->sheet->type === ProjectSheet::TYPE_COURSE){

                }
                break;
            case GameScore::TYPE_MEETING:
                break;
        }*/
    }
}
