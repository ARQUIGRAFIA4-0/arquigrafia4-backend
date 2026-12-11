<?php

namespace App\Notifications;

use App\Models\Collective;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Membro promovido a admin ou admin rebaixado a membro → o próprio membro.
 * Sem opção no e-mail.
 */
class CollectiveMemberRoleChanged extends ArquigrafiaNotification
{
    private array $actor;
    private array $collective;
    private bool $promoted;

    /** @param string $newRole "admin" (promovido) ou "member" (rebaixado) */
    public function __construct(User $actor, Collective $collective, string $newRole)
    {
        parent::__construct();
        $this->actor = NotificationData::actor($actor);
        $this->collective = NotificationData::collective($collective);
        $this->promoted = $newRole === 'admin';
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

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->collective['name'];

        return $this->mail(
            $notifiable,
            $this->promoted
                ? "Você agora administra o coletivo \"{$name}\""
                : "Você não administra mais o coletivo \"{$name}\"",
            $this->promoted
                ? "{$this->actor['name']} tornou você administrador(a) do coletivo \"{$name}\"."
                : "{$this->actor['name']} tirou sua função de administrador(a) do coletivo \"{$name}\". Você continua participando como membro.",
            'Ver coletivo',
            "/coletivos/{$this->collective['id']}",
        );
    }
}
