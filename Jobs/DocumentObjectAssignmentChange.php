<?php

namespace App\Jobs;

use App\Models\DocumentAssignment;
use App\Models\DocumentObject;
use App\Models\DocumentObjectStateHistory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DocumentObjectAssignmentChange implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $object_id;
    public int $assignment_stage;
    public int $assignment_type;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($object_id, $assignment_stage, $assignment_type)
    {
        $this->object_id = $object_id;
        $this->assignment_stage = $assignment_stage;
        $this->assignment_type = $assignment_type;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        /**
         * @var DocumentObject $object
         */
        $object = DocumentObject::query()->findOrFail($this->object_id);

        $next_stages = $object->document->assignments()
            ->where('document_assignments.document_assignment_id', $this->assignment_stage)
            ->where('document_assignments.type', $this->assignment_type)
            ->get();
        foreach ($next_stages as $next_stage){
            DocumentObjectStateHistory::create([
                'object_id' => $this->object_id,
                'state' => DocumentObjectStateHistory::STATE_SEND,
                'assignment_stage' => $next_stage->id,
                //'manager_id' => auth()->user()->id
            ]);
        }
    }
}
