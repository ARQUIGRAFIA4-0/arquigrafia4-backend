<?php

namespace App\Notifications;

use App\Models\Collective;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Membro removido por um admin → o membro removido. Não vale para quem sai
 * por conta própria. Sem opção no e-mail.
 */
class CollectiveMemberRemoved extends ArquigrafiaNotification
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

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->collective['name'];

        return $this->mail(
            $notifiable,
            "Você foi removido(a) do coletivo \"{$name}\"",
            "{$this->actor['name']} removeu você do coletivo \"{$name}\".",
            'Ver coletivo',
            "/coletivos/{$this->collective['id']}",
        );
    }
}
