<?php

namespace App\Notifications;

use App\Models\Collective;
use App\Models\CollectiveJoinRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Para os admins: alguém pediu para entrar no coletivo.
 */
class CollectiveJoinRequestCreated extends SiteNotification
{
    private array $actor;

    private array $collective;

    private array $joinRequest;

    public function __construct(User $requester, Collective $collective, CollectiveJoinRequest $joinRequest)
    {
        parent::__construct();

        $this->actor = NotificationData::actor($requester);
        $this->collective = NotificationData::collective($collective);
        $this->joinRequest = ['id' => $joinRequest->id, 'status' => $joinRequest->status];
    }

    public function databaseType(object $notifiable): string
    {
        return 'collective_join_request.created';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'actor' => $this->actor,
            'collective' => $this->collective,
            'join_request' => $this->joinRequest,
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return $this->message($notifiable, "Novo pedido para entrar no coletivo {$this->collective['name']}")
            ->line($this->plain($this->actor['name']).' quer entrar no coletivo '.$this->plain($this->collective['name']).'.')
            ->action('Ver o pedido', $this->siteUrl("coletivos/{$this->collective['id']}"))
            ->line('Como administrador do coletivo, você pode aceitar ou recusar o pedido.');
    }
}
