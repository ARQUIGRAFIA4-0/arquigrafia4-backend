<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base dos avisos sobre o que acontece no site.
 *
 * - Sempre grava na campanita (canal "database"), na hora: não depende do worker estar rodando.
 * - Também manda e-mail, em segundo plano, se a pessoa não o desligou (ver User::wantsNotificationEmail).
 *
 * Cada aviso define o tipo (que o frontend usa para o texto, o ícone e o link), os dados que a
 * campanita mostra e o e-mail. Os e-mails de conta (verificação e senha) não usam esta classe:
 * são sempre enviados.
 */
abstract class SiteNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Chave de User::NOTIFICATION_EMAIL_OPTIONS que desliga o e-mail deste aviso.
     * Nulo: sem opção própria, vai sempre que o e-mail estiver ligado.
     */
    protected const EMAIL_OPTION = null;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct()
    {
        // Se a ação estiver numa transação que falhar, o e-mail não sai.
        $this->afterCommit();
    }

    /** Tipo gravado na coluna `type`, ex.: "collective_join_request.created". */
    abstract public function databaseType(object $notifiable): string;

    /** Dados gravados na coluna `data`: o que a campanita mostra. */
    abstract public function toArray(object $notifiable): array;

    abstract public function toMail(User $notifiable): MailMessage;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if ($notifiable instanceof User && $notifiable->email && $notifiable->wantsNotificationEmail(static::EMAIL_OPTION)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /**
     * A campanita grava na hora; só o e-mail vai para a fila.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    protected function message(User $notifiable, string $subject): MailMessage
    {
        return (new MailMessage)
            ->subject($subject)
            ->greeting('Olá, '.$this->plain($notifiable->name).'!')
            ->salutation('Equipe '.config('app.name'));
    }

    protected function siteUrl(string $path): string
    {
        return rtrim(config('app.frontend_url'), '/').'/'.ltrim($path, '/');
    }

    /**
     * Nomes são digitados pelos usuários e o corpo do e-mail é Markdown:
     * sem isto, um nome poderia virar um link dentro da mensagem.
     */
    protected function plain(string $text): string
    {
        $singleLine = trim(preg_replace('/\s+/u', ' ', $text));

        return preg_replace('/([\\\\`*\[\]])/', '\\\\$1', $singleLine);
    }
}
