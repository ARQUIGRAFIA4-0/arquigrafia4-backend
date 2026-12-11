<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Para quem pediu: o pedido para entrar no coletivo foi aceito ou recusado.
 */
class JoinRequestReviewed extends SiteNotification
{
    public function __construct(
        public string $collectiveId,
        public string $collectiveName,
        public bool $approved,
    ) {
        $this->afterCommit();
    }

    public function toMail(User $notifiable): MailMessage
    {
        $result = $this->approved ? 'foi aceito' : 'não foi aceito';

        $mail = $this->message($notifiable, "Seu pedido para entrar no coletivo {$this->collectiveName} {$result}")
            ->line('Seu pedido para entrar no coletivo '.$this->plain($this->collectiveName)." {$result}.");

        if ($this->approved) {
            $mail->line('Agora você faz parte do coletivo.')
                ->action('Abrir o coletivo', $this->siteUrl("coletivos/{$this->collectiveId}"));
        }

        return $mail;
    }
}
