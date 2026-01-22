<?php

namespace App\Jobs;

use App\Models\Leaner;
use App\Models\ProjectLeaner;
use App\Models\ProjectSheet;
use App\Notifications\LeanerNewMeet;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Spatie\GoogleCalendar\Event;

class GoogleMeetEventUpdate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public ProjectSheet $sheet;
    public Leaner|null $leaner;
    public bool $sendNotification;

    /**
     * Create a new job instance.
     *
     * @param  \App\Models\ProjectSheet  $sheet
     * @return void
     */
    public function __construct(ProjectSheet $sheet, Leaner|null $leaner = null, bool $sendNotification = true)
    {
        $this->sheet = $sheet;
        $this->leaner = $leaner;
        $this->sendNotification = $sendNotification;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        if($this->sheet->type == ProjectSheet::TYPE_GOOGLE_MEET){
            if(!empty($this->sheet->data['date_start'])){
                if(!empty($this->sheet->data['event_id'])){
                    $event = Event::find($this->sheet->data['event_id']);
                }
                if(empty($event)){ $event = new Event(); }

                $users = ProjectLeaner::query()
                    ->leftJoin('leaners', 'leaners.id', 'project_leaners.leaner_id')
                    ->where('project_id', $this->sheet->project_id)
                    ->groupBy('leaners.email')
                    ->get(['leaners.email', 'leaners.name as displayName'])
                    ->toArray();

                $event->name = $this->sheet->title;
                $event->startDateTime = Carbon::createFromFormat('d.m.Y H:i', $this->sheet->data['date_start']);
                $event->endDateTime = !empty($this->sheet->data['date_end']) ? Carbon::createFromFormat('d.m.Y H:i', $this->sheet->data['date_end']) : $event->startDateTime->clone()->addHour();
                $event->sendUpdates = 'all';
                $event->attendees = $users;

                $conference = new \Google_Service_Calendar_ConferenceData();
                $conferenceRequest = new \Google_Service_Calendar_CreateConferenceRequest();
                $conferenceRequest->setRequestId('sheet_'.$this->sheet->id);
                $solutionKey = new \Google_Service_Calendar_ConferenceSolutionKey();
                $solutionKey->setType('hangoutsMeet');
                $conferenceRequest->setConferenceSolutionKey($solutionKey);
                $conference->setCreateRequest($conferenceRequest);
                $event->googleEvent->setConferenceData($conference);

                $eventData = $event->save(null, [
                    'conferenceDataVersion' => 1,
                ]);

                if(!empty($eventData) && !empty($eventData->googleEvent)){
                    $sheet_data = $this->sheet->data;
                    if(!empty($eventData->googleEvent->id)){
                        $sheet_data['event_id'] = $eventData->googleEvent->id;
                    }
                    if(!empty($eventData->googleEvent->hangoutLink)) {
                        $sheet_data['meet_url'] = $eventData->googleEvent->hangoutLink;
                    }
                    $this->sheet->data = $sheet_data;
                    $this->sheet->save();

                    if($this->sendNotification && !empty($sheet_data['meet_url'])){
                        if(!empty($this->leaner)){
                            $this->leaner->notify(new LeanerNewMeet($this->sheet));
                        }else{
                            $leaners = Leaner::query()
                                ->join('project_leaners', 'leaners.id', 'project_leaners.leaner_id')
                                ->where('project_id', $this->sheet->project_id)
                                ->groupBy('leaners.id')
                                ->get();
                            foreach ($leaners as $leaner){
                                $leaner->notify(new LeanerNewMeet($this->sheet));
                            }
                        }
                    }
                }
            }
        }
    }
}
