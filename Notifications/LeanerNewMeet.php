<?php

namespace App\Notifications;

use App\Models\GameBadge;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectLeaner;
use App\Models\ProjectCertificate;
use App\Models\ProjectSheet;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LeanerNewMeet extends Notification implements ShouldQueue
{
    use Queueable;

    protected ProjectSheet $projectSheet;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct(ProjectSheet $projectSheet)
    {
        $this->projectSheet = $projectSheet;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return ['mail', 'database'];
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable)
    {

        return (new MailMessage)
            ->subject('Онлайн встреча в рамках прохождения курса')
            ->markdown('mail.leaner.new_meeting', [
                'leaner' => $notifiable,
                'project' => $this->projectSheet->project,
                'meeting_date_time' => $this->projectSheet->data['date_start'],
                'meeting_url' => $this->projectSheet->data['meet_url'],
            ]);
    }

    public function __serialize()
    {
        return [
            'project_sheet_id' => $this->projectSheet->id,
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->projectSheet = ProjectSheet::query()
            ->where('id', $data['project_sheet_id'])
            ->firstOrFail();
    }

    /**
     * Get the array representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function toArray($notifiable)
    {
        return [
            'project_sheet_id' => $this->projectSheet->id,
        ];
    }

    public static function getNotificationParams($user_id, $data){
        $projectSheet = ProjectSheet::query()
            ->where('id', $data['project_sheet_id'] ?? '')
            ->first();
        $leaner = Leaner::query()
            ->where('id', $user_id)
            ->first();
        return [
            'projectSheet' => $projectSheet,
            'leaner' => $leaner,
        ];
    }

    public static function getNotificationHeader($params){
        $text = '';
        if(!empty($params['projectSheet'])){
            $text = 'Онлайн встреча в рамках прохождения курса';
        }
        return $text;
    }

    public static function getNotificationText($params){
        $text = '';
        if(!empty($params['projectSheet']) && !empty($params['leaner'])){
            $text = '<p>Уважаемый(-ая), '.$params['leaner']->name.'!</p>
<p>Вам назначена онлайн встреча на платформе Google Meet в рамках прохождения обучения по курсу '.$params['projectSheet']->project?->name.'.</p>
<p>Встреча состоится '.$params['projectSheet']->data['date_start'].'.</p>
<p>Ссылка для подключения <a href="'.$params['projectSheet']->data['meet_url'].'">'.$params['projectSheet']->data['meet_url'].'</a>.</p>';
            /*$text = __('front.new_course_assign_text', [
                'fio' => $params['leaner']->name,
                'project' => $params['project']->name,
                'url' => route('front.project.info', ['id' => $params['project']->id])
            ]);*/
        }
        return $text;
    }
}
