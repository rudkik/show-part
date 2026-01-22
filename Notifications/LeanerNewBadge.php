<?php

namespace App\Notifications;

use App\Models\GameBadge;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectLeaner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LeanerNewBadge extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @var \App\Models\GameBadge
     */
    protected $badge;
    /**
     * @var \App\Models\Project
     */
    protected $project;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct(GameBadge $badge, Project $project)
    {
        $this->badge = $badge;
        $this->project = $project;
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
//     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable)
    {
//        return (new MailMessage)
//            ->subject('Вы это заслужили!')
//            ->markdown('mail.leaner.new_badge', [
//                'leaner' => $notifiable,
//                'project' => $this->project,
//                'badge' => $this->badge,
//            ]);
    }

    public function __serialize()
    {
        return [
            'project_id' => $this->project->id,
            'badge_id' => $this->badge->id,
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->project = Project::query()
            ->where('id', $data['project_id'])
            ->firstOrFail();
        $this->badge = GameBadge::query()
            ->where('id', $data['badge_id'])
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
            'project_id' => $this->project->id,
            'badge_id' => $this->badge->id
        ];
    }

    public static function getNotificationParams($user_id, $data){
        $project = Project::query()
            ->where('id', $data['project_id'] ?? '')
            ->first();
        $badge = GameBadge::query()
            ->where('id', $data['badge_id'] ?? '')
            ->first();
        $leaner = Leaner::query()
            ->where('id', $user_id)
            ->first();
        return [
            'project' => $project,
            'badge' => $badge,
            'leaner' => $leaner,
        ];
    }

    public static function getNotificationHeader($params){
        $text = '';
        if(!empty($params['project'])){
            $text = 'Вы это заслужили!';
        }
        return $text;
    }

    public static function getNotificationText($params){
        $text = '';
        if(!empty($params['badge']) && !empty($params['leaner'])){
            $text = '<p>'.$params['leaner']->name.', поздравляем!</p><p>Вы заслужили новый бейдж - '.$params['badge']->name.'!</p>';
            /*$text = __('front.new_course_assign_text', [
                'fio' => $params['leaner']->name,
                'project' => $params['project']->name,
                'url' => route('front.project.info', ['id' => $params['project']->id])
            ]);*/
        }
        return $text;
    }
}
