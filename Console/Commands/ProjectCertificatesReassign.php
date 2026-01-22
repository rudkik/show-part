<?php

namespace App\Console\Commands;

use App\Jobs\LeanerCertificateAdd;
use App\Models\Project;
use App\Models\ProjectCertificate;
use App\Models\ProjectLeaner;
use App\Models\ProjectLeanerSheetStatus;
use App\Models\ProjectSheet;
use App\Notifications\LeanerProjectDeadline;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Notifications\Messages\MailMessage;

class ProjectCertificatesReassign extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'project:certificate-reassign';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reassign user certificates';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->info('Course certificates: ');
        $projectLeanerSheetStatuses = ProjectLeanerSheetStatus::query()
            ->with(['leaner', 'sheet', 'sheet.project'])
            ->leftJoin('project_sheets', 'project_sheets.id', '=', 'project_leaner_sheet_statuses.sheet_id')
            ->leftJoin('project_certificates', 'project_certificates.project_id', '=', 'project_sheets.project_id')
            ->whereNotNull('project_leaner_sheet_statuses.finished')
            ->where('project_sheets.type', ProjectSheet::TYPE_COURSE)
            ->where(function($model){
                $model->where('project_certificates.event', ProjectCertificate::EVENT_PASS_COURSE)
                    ->orWhereJsonContains('project_certificates.event', ProjectCertificate::EVENT_PASS_COURSE);
            })->groupBy(['project_leaner_sheet_statuses.leaner_id', 'project_leaner_sheet_statuses.sheet_id'])
            ->get();
        if(!empty($projectLeanerSheetStatuses) && count($projectLeanerSheetStatuses)>0){
            $this->withProgressBar($projectLeanerSheetStatuses, function(ProjectLeanerSheetStatus $projectLeanerSheetStatus){
                //$this->info('Leaner: ' . $projectLeanerSheetStatus->leaner->id . ', Project: ' . $projectLeanerSheetStatus->sheet->project_id . ', Sheet: ' . $projectLeanerSheetStatus->sheet_id);
                $cert = new LeanerCertificateAdd(
                    $projectLeanerSheetStatus->sheet->project,
                    $projectLeanerSheetStatus->leaner,
                    ProjectCertificate::EVENT_PASS_COURSE,
                    ['course_id' => $projectLeanerSheetStatus->sheet->course_id]
                );
                $cert->handle();
            });
        }
        $this->newLine();

        $this->info('Finish project certificates: ');
        $projectLeaners = ProjectLeaner::query()
            ->with(['leaner', 'project'])
            ->leftJoin('project_certificates', 'project_certificates.project_id', '=', 'project_leaners.project_id')
            ->where('project_leaners.state', ProjectLeaner::STATE_FINISH)
            ->where(function($model){
                $model->where('project_certificates.event', ProjectCertificate::EVENT_FINISH_PROJECT)
                    ->orWhereJsonContains('project_certificates.event', ProjectCertificate::EVENT_FINISH_PROJECT);
            })->groupBy(['project_leaners.leaner_id', 'project_leaners.project_id'])
            ->get();
        if(!empty($projectLeaners) && count($projectLeaners)>0){
            $this->withProgressBar($projectLeaners, function(ProjectLeaner $projectLeaner){
                $this->info('Leaner: ' . $projectLeaner->project_id . ', Project: ' . $projectLeaner->leaner_id);
                $cert = new LeanerCertificateAdd(
                    $projectLeaner->project,
                    $projectLeaner->leaner,
                    ProjectCertificate::EVENT_FINISH_PROJECT
                );
                $cert->handle();
            });
        }
        $this->newLine();

        $this->info('Tests certificates: ');
        $projectLeanerSheetStatuses = ProjectLeanerSheetStatus::query()
            ->with(['leaner', 'sheet', 'sheet.project'])
            ->leftJoin('project_sheets', 'project_sheets.id', '=', 'project_leaner_sheet_statuses.sheet_id')
            ->leftJoin('project_certificates', 'project_certificates.project_id', '=', 'project_sheets.project_id')
            ->whereNotNull('project_leaner_sheet_statuses.finished')
            ->where('project_sheets.type', ProjectSheet::TYPE_TEST)
            ->where(function($model){
                $model->where('project_certificates.event', ProjectCertificate::EVENT_PASS_TEST)
                    ->orWhereJsonContains('project_certificates.event', ProjectCertificate::EVENT_PASS_TEST);
            })->groupBy(['project_leaner_sheet_statuses.leaner_id', 'project_leaner_sheet_statuses.sheet_id'])
            ->get();
        if(!empty($projectLeanerSheetStatuses) && count($projectLeanerSheetStatuses)>0){
            $this->withProgressBar($projectLeanerSheetStatuses, function(ProjectLeanerSheetStatus $projectLeanerSheetStatus){
                //$this->info('Leaner: ' . $projectLeanerSheetStatus->leaner_id . ', Project: ' . $projectLeanerSheetStatus->sheet->project_id . ', Sheet: ' . $projectLeanerSheetStatus->sheet_id);
                $cert = new LeanerCertificateAdd(
                    $projectLeanerSheetStatus->sheet->project,
                    $projectLeanerSheetStatus->leaner,
                    ProjectCertificate::EVENT_PASS_TEST,
                    ['test_id' => (int) ($projectLeanerSheetStatus->sheet->data['test'] ?? 0)]
                );
                $cert->handle();
            });
        }
        $this->newLine();

        return Command::SUCCESS;
    }


}
