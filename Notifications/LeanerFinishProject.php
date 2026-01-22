<?php

namespace App\Notifications;

use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectLeaner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LeanerFinishProject extends Notification implements ShouldQueue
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
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return ['database'];//'mail',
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
            ->subject('Пользователь завершил Ваш курс '.$this->projectLeaner->project->name)
            ->markdown('mail.user.leaner_finish_project', [
                'user' => $notifiable,
                'leaner' => $this->projectLeaner->leaner,
                'project' => $this->projectLeaner->project,
                'project_url' => route('projects.project', ['id' => $this->projectLeaner->project_id, 'tab' => 'users'])
            ]);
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
            //'type' => 'leaner_finish_project',
            'project_id' => $this->projectLeaner->project_id,
            'leaner_id' => $this->projectLeaner->leaner_id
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
            $text = __('front.user_finish_course', ['name' => $params['project']->name]);
        }
        return $text;
    }

    public static function getNotificationText($params){
        $text = '';
        if(!empty($params['project']) && !empty($params['leaner'])){
            $text = __('front.user_finish_course_text', [
                'fio' => \Auth::user()->name,
                'leaner' => $params['leaner']->name,
                'project' => $params['project']->name,
                'url' => url('/admin/projects', $params['project']->id) . '?tab=users'
            ]);
        }
        return $text;
    }
}
