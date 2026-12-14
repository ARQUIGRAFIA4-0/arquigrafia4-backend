<?php

namespace App\Notifications;

use App\Models\Collective;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Para o membro: um admin o promoveu a admin do coletivo, ou tirou dele a função de admin.
 */
class CollectiveMemberRoleChanged extends SiteNotification
{
    private array $actor;

    private array $collective;

    public function __construct(User $actor, Collective $collective, private bool $promoted)
    {
        parent::__construct();

        $this->actor = NotificationData::actor($actor);
        $this->collective = NotificationData::collective($collective);
    }

    public function databaseType(object $notifiable): string
    {
        return $this->promoted ? 'collective_member.promoted' : 'collective_member.demoted';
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
        $actor = $this->plain($this->actor['name']);

        $subject = $this->promoted
            ? "Você agora administra o coletivo {$name}"
            : "Você não administra mais o coletivo {$name}";

        $line = $this->promoted
            ? "{$actor} concedeu a você a função de admin do coletivo ".$this->plain($name).'.'
            : "{$actor} retirou sua função de admin do coletivo ".$this->plain($name).'. Você continua como membro.';

        return $this->message($notifiable, $subject)
            ->line($line)
            ->action('Ver o coletivo', $this->siteUrl("coletivos/{$this->collective['id']}"));
    }
}
