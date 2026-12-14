<?php

namespace App\Notifications;

use App\Models\ImageSuggestion;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Para quem sugeriu: a sugestão foi aceita (toda ou em parte) ou recusada.
 */
class ImageSuggestionReviewed extends SiteNotification
{
    private array $actor;

    private array $image;

    private array $suggestion;

    private ?string $note;

    public function __construct(User $reviewer, VRACImage $image, ImageSuggestion $suggestion)
    {
        parent::__construct();

        $this->actor = NotificationData::actor($reviewer);
        $this->image = NotificationData::image($image);
        $this->suggestion = ['id' => $suggestion->id, 'status' => $suggestion->status];
        $this->note = filled($suggestion->review_note) ? $suggestion->review_note : null;
    }

    public function databaseType(object $notifiable): string
    {
        return 'image_suggestion.reviewed';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'actor' => $this->actor,
            'image' => $this->image,
            'suggestion' => $this->suggestion,
            'review_note' => $this->note,
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $title = $this->plain($this->image['title'] ?? 'sem título');

        $result = match ($this->suggestion['status']) {
            'accepted' => 'foi aceita',
            'partially_accepted' => 'foi aceita em parte',
            default => 'não foi aceita',
        };

        $mail = $this->message($notifiable, "Sua sugestão para a imagem “{$title}” {$result}")
            ->line('Sua sugestão para a imagem “'.$title."” {$result}.");

        if ($this->note) {
            $mail->line($this->plain($this->actor['name']).' deixou este recado:')
                ->line('> '.$this->plain($this->note));
        }

        return $mail->action('Ver a imagem', $this->siteUrl("explore/dados/image/{$this->image['id']}"));
    }
}
