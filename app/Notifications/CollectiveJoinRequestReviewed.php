<?php

namespace App\Notifications;

use App\Models\Collective;
use App\Models\CollectiveJoinRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Para quem pediu: o pedido para entrar no coletivo foi aceito ou recusado.
 */
class CollectiveJoinRequestReviewed extends SiteNotification
{
    private array $actor;

    private array $collective;

    private array $joinRequest;

    public function __construct(User $reviewer, Collective $collective, CollectiveJoinRequest $joinRequest)
    {
        parent::__construct();

        $this->actor = NotificationData::actor($reviewer);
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

    public function toMail(User $notifiable): MailMessage
    {
        $name = $this->collective['name'];
        $result = $this->joinRequest['status'] === 'approved' ? 'foi aceito' : 'não foi aceito';

        $mail = $this->message($notifiable, "Seu pedido para entrar no coletivo {$name} {$result}")
            ->line('Seu pedido para entrar no coletivo '.$this->plain($name)." {$result}.");

        if ($this->joinRequest['status'] === 'approved') {
            $mail->line('Agora você faz parte do coletivo.')
                ->action('Abrir o coletivo', $this->siteUrl("coletivos/{$this->collective['id']}"));
        }

        return $mail;
    }
}
