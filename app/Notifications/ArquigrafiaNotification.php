<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base dos avisos da central de notificações.
 *
 * - Sempre grava na central (canal "database"), na hora: a central não
 *   depende do worker estar rodando.
 * - Também manda e-mail se a pessoa quiser (ver User::wantsNotificationEmail),
 *   em segundo plano, na fila "mail".
 * - afterCommit: se a ação estiver numa transação que falhar, nada é enviado.
 *
 * Cada aviso define o tipo (que o frontend usa para o texto, o ícone e o
 * link), os dados e o e-mail.
 */
abstract class ArquigrafiaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Chave de User::NOTIFICATION_EMAIL_OPTIONS que desliga o e-mail deste
     * aviso. Nulo: sem opção própria, vai sempre que o e-mail estiver ligado.
     */
    protected const EMAIL_OPTION = null;

    public function __construct()
    {
        $this->afterCommit();
    }

    /** Tipo gravado na coluna `type`, ex.: "image_suggestion.created". */
    abstract public function databaseType(object $notifiable): string;

    /** Dados gravados na coluna `data` (o que a central mostra). */
    abstract public function toArray(object $notifiable): array;

    abstract public function toMail(object $notifiable): MailMessage;

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (
            $notifiable instanceof User
            && $notifiable->email
            && $notifiable->wantsNotificationEmail(static::EMAIL_OPTION)
        ) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /** @return array<string, string> */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    /** @return array<string, string> */
    public function viaQueues(): array
    {
        return ['mail' => 'mail'];
    }

    /**
     * E-mail no formato comum a todos os avisos: saudação, o texto do aviso,
     * um botão para a página e, no fim, onde mudar as preferências.
     */
    protected function mail(object $notifiable, string $subject, string $line, ?string $actionText = null, ?string $actionPath = null): MailMessage
    {
        $message = (new MailMessage)
            ->subject($subject)
            ->greeting('Olá, ' . $notifiable->name . '!')
            ->line($line);

        if ($actionText && $actionPath) {
            $message->action($actionText, NotificationData::frontendUrl($actionPath));
        }

        return $message
            ->line('Para escolher quais avisos receber por e-mail, acesse suas preferências: ' . NotificationData::frontendUrl('/eu/editar#notificacoes'))
            ->salutation('Equipe ' . config('app.name', 'ARQUIGRAFIA'));
    }
}
