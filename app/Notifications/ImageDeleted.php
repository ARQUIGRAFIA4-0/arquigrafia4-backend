<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\VRACore\VRACImage;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Imagem excluída por outra pessoa do coletivo → quem enviou a imagem.
 * Sem opção no e-mail e sem link: a imagem não existe mais.
 */
class ImageDeleted extends ArquigrafiaNotification
{
    private array $actor;
    private array $image;
    private ?array $collective;

    /** Chamar antes de excluir: o título vem da imagem. */
    public function __construct(User $actor, VRACImage $image)
    {
        parent::__construct();
        $this->actor = NotificationData::actor($actor);
        $this->image = NotificationData::image($image);
        $this->collective = $image->collective ? NotificationData::collective($image->collective) : null;
    }

    public function databaseType(object $notifiable): string
    {
        return 'image.deleted';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'actor' => $this->actor,
            'image' => $this->image,
            'collective' => $this->collective,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $title = $this->image['title'] ?? 'sem título';
        $where = $this->collective ? " do coletivo \"{$this->collective['name']}\"" : '';

        $message = $this->mail(
            $notifiable,
            'Uma imagem sua foi excluída',
            "{$this->actor['name']} excluiu sua imagem \"{$title}\"{$where}.",
        );
        $message->introLines[] = 'Se quiser a imagem no Arquigrafia de novo, é preciso enviá-la outra vez.';

        return $message;
    }
}
