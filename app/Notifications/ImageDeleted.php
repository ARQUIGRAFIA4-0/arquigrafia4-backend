<?php

namespace App\Notifications;

use App\Models\Collective;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Para quem enviou a imagem: outra pessoa do coletivo a excluiu.
 * Deve ser criado antes de excluir, porque guarda o título da imagem.
 */
class ImageDeleted extends SiteNotification
{
    private array $actor;

    private array $image;

    private ?array $collective;

    public function __construct(User $actor, VRACImage $image, ?Collective $collective)
    {
        parent::__construct();

        $this->actor = NotificationData::actor($actor);
        $this->image = NotificationData::image($image);
        $this->collective = $collective ? NotificationData::collective($collective) : null;
    }

    public function databaseType(object $notifiable): string
    {
        return 'image.deleted';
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
        $where = $this->collective ? ' do coletivo '.$this->plain($this->collective['name']) : '';

        return $this->message($notifiable, 'Uma imagem sua foi excluída')
            ->line($this->plain($this->actor['name'])." excluiu sua imagem “{$title}”{$where}.")
            ->line('Para ter a imagem de volta no ARQUIGRAFIA, é preciso enviá-la novamente.');
    }
}
