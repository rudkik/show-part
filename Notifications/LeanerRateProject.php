<?php

namespace App\Notifications;

use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectRating;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LeanerRateProject extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @var \App\Models\ProjectRating
     */
    protected $projectRating;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct(ProjectRating $projectRating)
    {
        $this->projectRating = $projectRating;
    }

    public function __serialize()
    {
        return [
            'project_id' => $this->projectRating->project_id,
            'leaner_id' => $this->projectRating->leaner_id,
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->projectRating = ProjectRating::query()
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
            ->subject('На Ваш курс '.$this->projectRating->project->name . ' оставлен новый отзыв')
            ->markdown('mail.user.leaner_rate_project', [
                'user' => $notifiable,
                'leaner' => $this->projectRating->leaner,
                'project' => $this->projectRating->project,
                'project_url' => route('projects.project', ['id' => $this->projectRating->project_id, 'tab' => 'reviews'])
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
            //'type' => 'leaner_rate_project',
            'project_id' => $this->projectRating->project_id,
            'leaner_id' => $this->projectRating->leaner_id,
        ];
    }

    public static function getNotificationParams($user_id, $data){
        $project = Project::query()
            ->where('id', $data['project_id'] ?? '')
            ->first();
        $leaner = Leaner::query()
            ->where('id', $data['leaner_id'] ?? '')
            ->first();
        return [
            'project' => $project,
            'leaner' => $leaner,
        ];
    }

    public static function getNotificationHeader($params){
        $text = '';
        if(!empty($params['project'])){
            $text = __('front.project_new_review', ['name' => $params['project']->name]);
        }
        return $text;
    }

    public static function getNotificationText($params){
        $text = '';
        if(!empty($params['project']) && !empty($params['leaner'])){
            $text = __('front.project_new_review_text', [
                'fio' => \Auth::user()->name,
                'leaner' => $params['leaner']->name,
                'project' => $params['project']->name,
                'url' => url('/admin/projects/' . $params['project']->id) . '?tab=reviews'
            ]);
        }
        return $text;
    }
}
