<?php

namespace App\Notifications;

use App\Models\Collective;
use App\Models\CollectiveJoinRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/** Pedido para participar de um coletivo → admins do coletivo. Sem opção no e-mail. */
class CollectiveJoinRequestCreated extends ArquigrafiaNotification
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

    public function toMail(object $notifiable): MailMessage
    {
        return $this->mail(
            $notifiable,
            "Novo pedido para participar de \"{$this->collective['name']}\"",
            "{$this->actor['name']} pediu para participar do coletivo \"{$this->collective['name']}\", que você administra.",
            'Ver coletivo',
            "/coletivos/{$this->collective['id']}",
        );
    }
}
