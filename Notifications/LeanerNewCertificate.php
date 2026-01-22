<?php

namespace App\Notifications;

use App\Models\GameBadge;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectLeaner;
use App\Models\ProjectCertificate;
use App\Models\ProjectLeanerCertificate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LeanerNewCertificate extends Notification implements ShouldQueue
{
    use Queueable;

    protected ProjectLeanerCertificate $leanerCertificate;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct(ProjectLeanerCertificate $leanerCertificate)
    {
        $this->leanerCertificate = $leanerCertificate;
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
            ->subject('Получен новый сертификат')
            ->markdown('mail.leaner.new_certificate', [
                'leaner' => $notifiable,
                'certificate' => $this->leanerCertificate->projectCertificate->certificate,
                'event_name' => $this->leanerCertificate->projectCertificate->eventForName(),
                'certificate_url' => route('front.certificates.download', $this->leanerCertificate->id, true)
            ]);
    }

    public function __serialize()
    {
        return [
            'leaner_certificate_id' => $this->leanerCertificate->id,
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->leanerCertificate = ProjectLeanerCertificate::query()
            ->where('id', $data['leaner_certificate_id'])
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
            'leaner_certificate_id' => $this->leanerCertificate->id,
        ];
    }

    public static function getNotificationParams($user_id, $data){
        $leanerCertificate = ProjectLeanerCertificate::query()
            ->where('id', $data['leaner_certificate_id'] ?? '')
            ->first();
        $leaner = Leaner::query()
            ->where('id', $user_id)
            ->first();
        return [
            'leanerCertificate' => $leanerCertificate,
            'leaner' => $leaner,
        ];
    }

    public static function getNotificationHeader($params){
        $text = '';
        if(!empty($params['leanerCertificate'])){
            $text = 'Получен новый сертификат';
        }
        return $text;
    }

    public static function getNotificationText($params){
        $text = '';
        if(!empty($params['leanerCertificate']) && !empty($params['leaner'])){
            $text = '<p>Уважаемый(-ая), '.$params['leaner']->name.'!</p><p>С огромной радостью, сообщаем Вам о получении сертификата '.$params['leanerCertificate']->projectCertificate?->certificate?->name.' за '.$params['leanerCertificate']->projectCertificate?->eventForName().'.</p>';
            /*$text = __('front.new_course_assign_text', [
                'fio' => $params['leaner']->name,
                'project' => $params['project']->name,
                'url' => route('front.project.info', ['id' => $params['project']->id])
            ]);*/
        }
        return $text;
    }
}
