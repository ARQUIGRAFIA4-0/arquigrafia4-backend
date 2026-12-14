<?php

namespace App\Notifications;

use App\Models\ImageSuggestion;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Para quem enviou a imagem: alguém sugeriu mudanças nela.
 */
class ImageSuggestionCreated extends SiteNotification
{
    protected const EMAIL_OPTION = 'image_suggestion_created';

    private array $actor;

    private array $image;

    private array $suggestion;

    public function __construct(User $author, VRACImage $image, ImageSuggestion $suggestion)
    {
        parent::__construct();

        $this->actor = NotificationData::actor($author);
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

    public function toMail(User $notifiable): MailMessage
    {
        $title = $this->plain($this->image['title'] ?? 'sem título');

        return $this->message($notifiable, 'Há uma nova sugestão para a sua imagem')
            ->line($this->plain($this->actor['name'])." sugeriu mudanças na sua imagem “{$title}”.")
            ->line('A sugestão só é aplicada se você aceitar.')
            ->action('Ver a sugestão', $this->siteUrl("explore/sugestoes/image/{$this->image['id']}"));
    }
}
