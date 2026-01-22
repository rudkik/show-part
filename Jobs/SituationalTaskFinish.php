<?php

namespace App\Jobs;

use App\Models\Leaner;
use App\Models\ProjectLeanerSheetStatus;
use App\Models\ProjectLeanerSituationalTask;
use App\Models\ProjectLeanerSituationalTaskReview;
use Carbon\Carbon;
use Doctrine\DBAL\Query\QueryBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SituationalTaskFinish implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $situationalTask;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(ProjectLeanerSituationalTask $situationalTask)
    {
        $this->situationalTask = $situationalTask;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $sheet = $this->situationalTask->sheet ?? null;
        $evaluations_count = (int)($sheet->data['evaluations_count'] ?? 0);
        // Not need evaluations for any
        if($evaluations_count === 0){
            $sheetStatus = ProjectLeanerSheetStatus::query()
                ->where('leaner_id', $this->situationalTask->leaner_id)
                ->where('sheet_id', $this->situationalTask->sheet_id)
                ->first();
            if(!empty($sheetStatus) && empty($sheetStatus->finished)){
                $sheetStatus->finished = Carbon::now();
                $sheetStatus->save();
            }
            return;
        }

        $project = $this->situationalTask->project ?? null;
        $leaner = $this->situationalTask->leaner ?? null;
        $leaners = $project->leaners;

        // Finish first users
        $finishedUsers = Leaner::query()
            ->leftJoin('project_leaner_situational_tasks', 'project_leaner_situational_tasks.leaner_id', '=', 'leaners.id')
            ->where('project_leaner_situational_tasks.sheet_id', $sheet->id)
            ->where('project_leaner_situational_tasks.project_id', $this->situationalTask->project_id)
            ->whereNotNull('project_leaner_situational_tasks.finished')
            ->orderBy('project_leaner_situational_tasks.finished', 'asc')
            ->limit(count($leaners) - $evaluations_count - 1)
            ->select('leaners.*')
            ->get();
        $finishedUsersIds = $finishedUsers->pluck('id')->toArray();

        $userEvaluationsCount = ProjectLeanerSituationalTaskReview::query()
            ->leftJoin('project_leaner_situational_tasks', 'project_leaner_situational_tasks.id', '=', 'project_leaner_situational_task_reviews.answer_id')
            ->select(['project_leaner_situational_task_reviews.leaner_id', \DB::raw('COUNT(DISTINCT project_leaner_situational_task_reviews.answer_id) as kol')])
            ->groupBy('project_leaner_situational_task_reviews.leaner_id')
            ->whereIn('project_leaner_situational_task_reviews.leaner_id', $finishedUsersIds)
            ->pluck('kol', 'leaner_id')->toArray();
        $evaluatedUsersCount = ProjectLeanerSituationalTaskReview::query()
            ->leftJoin('project_leaner_situational_tasks', 'project_leaner_situational_tasks.id', '=', 'project_leaner_situational_task_reviews.answer_id')
            ->select(['project_leaner_situational_tasks.leaner_id', \DB::raw('COUNT(DISTINCT project_leaner_situational_task_reviews.answer_id) as kol')])
            ->groupBy('project_leaner_situational_tasks.leaner_id')
            ->whereIn('project_leaner_situational_tasks.leaner_id', $finishedUsersIds)
            ->pluck('kol', 'leaner_id')->toArray();

        foreach ($finishedUsers as $finishedUser){
            $user_evaluations_count = $userEvaluationsCount[$finishedUser->id] ?? 0;
            $evaluated_users_count = $evaluatedUsersCount[$finishedUser->id] ?? 0;
            if($user_evaluations_count >= $evaluations_count && $evaluated_users_count >= $evaluations_count){
                $sheetStatus = ProjectLeanerSheetStatus::query()
                    ->where('leaner_id', $finishedUser->id)
                    ->where('sheet_id', $this->situationalTask->sheet_id)
                    ->first();
                if(!empty($sheetStatus) && empty($sheetStatus->finished)){
                    $sheetStatus->finished = Carbon::now();
                    $sheetStatus->save();
                }
            }
        }




        $notClosedUserTasks = ProjectLeanerSituationalTask::query()
            /*->leftJoin('project_leaner_sheet_statuses', function(JoinClause $join){
                $join->on('project_leaner_sheet_statuses.leaner_id', '=', 'project_leaner_situational_tasks.leaner_id')
                    ->on('project_leaner_sheet_statuses.sheet_id', '=', 'project_leaner_situational_tasks.sheet_id');
            })*/
            ->where('project_leaner_situational_tasks.sheet_id', $sheet->id)
            ->where('project_leaner_situational_tasks.project_id', $this->situationalTask->project_id)
            //->whereNull('project_leaner_sheet_statuses.finished')
            ->whereNotNull('project_leaner_situational_tasks.finished')
            ->where('project_leaner_situational_tasks.leaner_id', '<>', $this->situationalTask->leaner_id)
            ->orderBy('project_leaner_situational_tasks.finished', 'DESC')
            ->limit($evaluations_count)
            ->pluck('project_leaner_situational_tasks.id', 'project_leaner_situational_tasks.leaner_id')
            ->toArray();
        // assign evaluations for user
        foreach ($notClosedUserTasks as $leaner_id=>$task_id){
            $review = new ProjectLeanerSituationalTaskReview([
                'answer_id' => $task_id,
                'leaner_id' => $this->situationalTask->leaner_id
            ]);
            $review->save();
        }

        // assign user to evaluation
        foreach ($notClosedUserTasks as $leaner_id=>$task_id){
            $review = new ProjectLeanerSituationalTaskReview([
                'answer_id' => $this->situationalTask->id,
                'leaner_id' => $leaner_id
            ]);
            $review->save();
        }
    }
}
