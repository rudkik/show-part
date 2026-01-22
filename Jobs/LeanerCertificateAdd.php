<?php

namespace App\Jobs;

use App\Models\GameLeanerScore;
use App\Models\GameScore;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectCertificate;
use App\Models\ProjectLeanerCertificate;
use App\Models\ProjectLeanerTestTimer;
use App\Models\ProjectSheet;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class LeanerCertificateAdd implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $project;
    public $leaner;
    public $event;
    public $extra_data;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(Project $project, Leaner $leaner, $event, $extra_data = null)
    {
        $this->project = $project;
        $this->leaner = $leaner;
        $this->event = $event;
        $this->extra_data = $extra_data;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $event = $this->event;
        $certificates = ProjectCertificate::query()
            ->where('project_id', $this->project->id)
            ->where(function($model) use ($event){
                $model->where('event', $event)
                    ->orWhereJsonContains('event', $event);
            })
            ->get();
        foreach ($certificates as $certificate){
            $leanerCertificate = ProjectLeanerCertificate::query()
                ->where('project_certificate_id', $certificate->id)
                ->where('leaner_id', $this->leaner->id)
                ->first();
            if(empty($leanerCertificate)){
                $leanerCertificate = new ProjectLeanerCertificate();
                $leanerCertificate->projectCertificate()->associate($certificate);
                $leanerCertificate->leaner()->associate($this->leaner);
                $leanerCertificate->data = null;
            }
            if(!empty($this->extra_data)){
                $leanerCertificate->data = array_merge($leanerCertificate->data ?? [], $this->extra_data);
            }
            if(!empty($certificate->data['date'])){
                $leanerCertificate->data = array_merge($leanerCertificate->data ?? [], ['date' => $certificate->data['date']]);
            }
            $leanerCertificate->save();
        }
        /*switch ($this->event){
            case ProjectCertificate::EVENT_FINISH_PROJECT:
                break;
            case ProjectCertificate::EVENT_PASS_COURSE:
                break;
            case ProjectCertificate::EVENT_PASS_TEST:
                break;
        }*/
    }
}
