<?php

namespace App\Notifications;

use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectLeaner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LeanerProjectDeadline extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @var \App\Models\ProjectLeaner
     */
    protected $projectLeaner;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct(ProjectLeaner $projectLeaner)
    {
        $this->projectLeaner = $projectLeaner;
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
            ->subject('Напоминание о прохождении курса')
            ->markdown('mail.leaner.project_deadline', [
                'leaner' => $notifiable,
                'projectLeaner' => $this->projectLeaner,
                'project_url' => route('front.project.info', ['id' => $this->projectLeaner->project_id])
            ]);
    }

    public function __serialize()
    {
        return [
            'project_id' => $this->projectLeaner->project_id,
            'leaner_id' => $this->projectLeaner->leaner_id,
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->projectLeaner = ProjectLeaner::query()
            ->where('project_id', $data['project_id'])
            ->where('leaner_id', $data['leaner_id'])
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
            //'type' => 'leaner_add_to_project',
            'project_id' => $this->projectLeaner->project_id
        ];
    }

    public static function getNotificationParams($user_id, $data){
        $project = Project::query()
            ->where('id', $data['project_id'] ?? '')
            ->first();
        $leaner = Leaner::query()
            ->where('id', $user_id)
            ->first();
        return [
            'project' => $project,
            'leaner' => $leaner,
        ];
    }

    public static function getNotificationHeader($params){
        $text = '';
        if(!empty($params['project'])){
            $text = 'Напоминание о прохождении курса';
        }
        return $text;
    }

    public static function getNotificationText($params){
        $text = '';
        if(!empty($params['project']) && !empty($params['leaner'])){
            $text = '<p>Уважаемый(-ая) '.$params['leaner']->name.',</p><p>Напоминаем Вам о том, что крайний срок прохождения курса '.$params['project']->name.' - '.$params['project']?->valid_before?->format("d.m.Y").'</p><a class="btn btn-primary" href="'.route('front.project.info', ['id' => $params['project']->id]).'">Перейти к обучению</a>';
            /*$text = __('front.new_course_assign_text', [
                'fio' => $params['leaner']->name,
                'project' => $params['project']->name,
                'url' => route('front.project.info', ['id' => $params['project']->id])
            ]);*/
        }
        return $text;
    }
}
