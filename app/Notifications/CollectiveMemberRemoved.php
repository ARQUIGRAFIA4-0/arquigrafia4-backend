<?php

namespace App\Notifications;

use App\Models\Collective;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Para o membro: um admin o removeu do coletivo. Quem sai por conta própria não recebe aviso.
 */
class CollectiveMemberRemoved extends SiteNotification
{
    private array $actor;

    private array $collective;

    public function __construct(User $actor, Collective $collective)
    {
        parent::__construct();

        $this->actor = NotificationData::actor($actor);
        $this->collective = NotificationData::collective($collective);
    }

    public function databaseType(object $notifiable): string
    {
        return 'collective_member.removed';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'actor' => $this->actor,
            'collective' => $this->collective,
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $name = $this->collective['name'];

        return $this->message($notifiable, "Você não faz mais parte do coletivo {$name}")
            ->line($this->plain($this->actor['name']).' removeu você do coletivo '.$this->plain($name).'.')
            ->action('Ver o coletivo', $this->siteUrl("coletivos/{$this->collective['id']}"));
    }
}
