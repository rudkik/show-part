<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Models\ProjectLeaner;
use App\Notifications\LeanerProjectDeadline;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Notifications\Messages\MailMessage;

class ProjectDeadlineNotification extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'project:deadline';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send notifications to leaners about project deadlines';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $projects = Project::query()
            ->whereNotNull('valid_before')
            ->where(function ($query){
                $query->where('valid_before', '=', Carbon::now()->addWeek(1))
                    ->where('valid_before', '=', Carbon::now()->addDay(), 'or');
            })->get();
        if(!empty($projects) && count($projects)>0){
            $this->withProgressBar($projects, function(Project $project){
                $this->sendProjectNotifications($project);
            });
        }

        return Command::SUCCESS;
    }

    private function sendProjectNotifications(Project $project){
        $projectLeaners = ProjectLeaner::query()
            ->where('project_id', $project->id)
            ->whereNotIn('state', [ProjectLeaner::STATE_FINISH, ProjectLeaner::STATE_EXPIRED])
            ->get();
        foreach ($projectLeaners as $projectLeaner){
            $projectLeaner->leaner->notify(new LeanerProjectDeadline($projectLeaner));
        }
    }
}
