<?php

namespace App\Notifications;

use App\Models\Collective;
use App\Models\CollectiveJoinRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/** Pedido para participar aceito ou recusado → quem pediu. Sem opção no e-mail. */
class CollectiveJoinRequestReviewed extends ArquigrafiaNotification
{
    private array $actor;
    private array $collective;
    private array $joinRequest;

    public function __construct(User $admin, Collective $collective, CollectiveJoinRequest $joinRequest)
    {
        parent::__construct();
        $this->actor = NotificationData::actor($admin);
        $this->collective = NotificationData::collective($collective);
        $this->joinRequest = ['id' => $joinRequest->id, 'status' => $joinRequest->status];
    }

    public function databaseType(object $notifiable): string
    {
        return 'collective_join_request.reviewed';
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
        $name = $this->collective['name'];
        $approved = $this->joinRequest['status'] === 'approved';

        return $this->mail(
            $notifiable,
            $approved
                ? "Seu pedido para participar de \"{$name}\" foi aceito"
                : "Seu pedido para participar de \"{$name}\" foi recusado",
            $approved
                ? "{$this->actor['name']} aceitou seu pedido. Agora você participa do coletivo \"{$name}\"."
                : "{$this->actor['name']} recusou seu pedido para participar do coletivo \"{$name}\".",
            'Ver coletivo',
            "/coletivos/{$this->collective['id']}",
        );
    }
}
