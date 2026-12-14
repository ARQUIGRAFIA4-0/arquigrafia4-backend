<?php

namespace App\Notifications;

use App\Models\Collective;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Para quem enviou a imagem: outra pessoa do coletivo a tirou do coletivo.
 * A imagem continua sendo de quem a enviou.
 */
class ImageRemovedFromCollective extends SiteNotification
{
    private array $actor;

    private array $image;

    private array $collective;

    public function __construct(User $actor, VRACImage $image, Collective $collective)
    {
        parent::__construct();

        $this->actor = NotificationData::actor($actor);
        $this->image = NotificationData::image($image);
        $this->collective = NotificationData::collective($collective);
    }

    public function databaseType(object $notifiable): string
    {
        return 'image.removed_from_collective';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'actor' => $this->actor,
            'image' => $this->image,
            'collective' => $this->collective,
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $title = $this->plain($this->image['title'] ?? 'sem título');

        return $this->message($notifiable, 'Uma imagem sua saiu de um coletivo')
            ->line($this->plain($this->actor['name'])." tirou sua imagem “{$title}” do coletivo ".$this->plain($this->collective['name']).'.')
            ->action('Ver a imagem', $this->siteUrl("explore/dados/image/{$this->image['id']}"));
    }
}
