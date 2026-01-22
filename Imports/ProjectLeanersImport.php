<?php

namespace App\Imports;

use App\Events\CreatedLeaner;
use App\Jobs\GoogleMeetEventUpdate;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectLeaner;
use App\Models\ProjectSheet;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ProjectLeanersImport implements ToModel, WithHeadingRow, WithBatchInserts, WithChunkReading, ShouldQueue
{
    use Importable;

    public function __construct($project)
    {
        $this->project = $project;
    }

    /**
    * @param array $row
    *
    * @return \Illuminate\Database\Eloquent\Model|null
    */
    public function model(array $row)
    {
        $leaner = Leaner::query()->where('email', '=', $row['email'])->first();
        if($leaner){
            $projectLeaner = ProjectLeaner::query()
                ->where('project_id', '=', $this->project->id)
                ->where('leaner_id', '=', $leaner->id)
                ->first();
            if($projectLeaner){
                return null;
            }
        }else{
            $password = Str::random(8);
            $leaner = new Leaner(['orig_password' => $password, 'password' => Hash::make($password)]);
            $leaner->name = $row['fio'];
            $leaner->email = $row['email'];
            $leaner->phone = $row['phone'];
            $leaner->latest_company_id = $this->project->company_id ?? null;
            if(!$leaner->save()){
                return null;
            }
            event(new CreatedLeaner($leaner));
        }

        if($leaner?->id){
            $projectLeaner = new ProjectLeaner();
            $projectLeaner->project()->associate($this->project);
            $projectLeaner->leaner()->associate($leaner);
            return $projectLeaner;
        }

        return null;
    }

    public function batchSize(): int
    {
        return 100;
    }

    public function chunkSize(): int
    {
        return 100;
    }

    public function uniqueBy()
    {
        return 'email';
    }
}
