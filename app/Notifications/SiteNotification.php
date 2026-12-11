<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base dos avisos por e-mail sobre o que acontece no site.
 * Vão para a fila (não atrasam a requisição) e respeitam a preferência do usuário.
 * Os e-mails de conta (verificação e senha) não usam esta classe: são sempre enviados.
 */
abstract class SiteNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return $notifiable->email_notifications ? ['mail'] : [];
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
