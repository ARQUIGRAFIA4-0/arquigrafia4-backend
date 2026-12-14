<?php

namespace App\Notifications;

use App\Models\Collective;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Para os membros: um admin excluiu o coletivo. Quem excluiu não recebe aviso.
 */
class CollectiveDeleted extends SiteNotification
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
        return 'collective.deleted';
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

        return $this->message($notifiable, "O coletivo {$name} foi excluído")
            ->line($this->plain($this->actor['name']).' excluiu o coletivo '.$this->plain($name).', do qual você era membro.');
    }
}
