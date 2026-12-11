<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Para os admins: alguém pediu para entrar no coletivo.
 */
class JoinRequestReceived extends SiteNotification
{
    public function __construct(
        public string $collectiveId,
        public string $collectiveName,
        public string $requesterName,
    ) {
        $this->afterCommit();
    }

    public function toMail(User $notifiable): MailMessage
    {
        return $this->message($notifiable, "Novo pedido para entrar no coletivo {$this->collectiveName}")
            ->line($this->plain($this->requesterName).' quer entrar no coletivo '.$this->plain($this->collectiveName).'.')
            ->action('Ver o pedido', $this->siteUrl("coletivos/{$this->collectiveId}"))
            ->line('Como administrador do coletivo, você pode aceitar ou recusar o pedido.');
    }
}
