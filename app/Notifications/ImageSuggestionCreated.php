<?php

namespace App\Notifications;

use App\Models\ImageSuggestion;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use Illuminate\Notifications\Messages\MailMessage;

/** Nova sugestão de metadados → quem enviou a imagem. Pode ser desligado no e-mail. */
class ImageSuggestionCreated extends ArquigrafiaNotification
{
    protected const EMAIL_OPTION = 'image_suggestion_created';

    private array $actor;
    private array $image;
    private array $suggestion;

    public function __construct(User $actor, VRACImage $image, ImageSuggestion $suggestion)
    {
        parent::__construct();
        $this->actor = NotificationData::actor($actor);
        $this->image = NotificationData::image($image);
        $this->suggestion = ['id' => $suggestion->id, 'status' => $suggestion->status];
    }

    public function databaseType(object $notifiable): string
    {
        return 'image_suggestion.created';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'actor' => $this->actor,
            'image' => $this->image,
            'suggestion' => $this->suggestion,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $title = $this->image['title'] ?? 'sem título';

        return $this->mail(
            $notifiable,
            'Nova sugestão na sua imagem',
            "{$this->actor['name']} sugeriu alterações nos dados da sua imagem \"{$title}\".",
            'Ver sugestão',
            "/explore/sugestoes/image/{$this->image['id']}",
        );
    }
}
