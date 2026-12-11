<?php

namespace App\Notifications;

use App\Models\ImageSuggestion;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use Illuminate\Notifications\Messages\MailMessage;

/** Sugestão aceita, aceita em parte ou recusada → quem sugeriu. Sem opção no e-mail. */
class ImageSuggestionReviewed extends ArquigrafiaNotification
{
    private const STATUS_TEXT = [
        'accepted' => ['verbo' => 'aceitou', 'assunto' => 'Sua sugestão foi aceita'],
        'partially_accepted' => ['verbo' => 'aceitou em parte', 'assunto' => 'Sua sugestão foi aceita em parte'],
        'rejected' => ['verbo' => 'recusou', 'assunto' => 'Sua sugestão foi recusada'],
    ];

    private array $actor;
    private array $image;
    private array $suggestion;
    private ?string $reviewNote;

    public function __construct(User $reviewer, VRACImage $image, ImageSuggestion $suggestion)
    {
        parent::__construct();
        $this->actor = NotificationData::actor($reviewer);
        $this->image = NotificationData::image($image);
        $this->suggestion = ['id' => $suggestion->id, 'status' => $suggestion->status];
        $this->reviewNote = $suggestion->review_note;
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
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $text = self::STATUS_TEXT[$this->suggestion['status']]
            ?? ['verbo' => 'revisou', 'assunto' => 'Sua sugestão foi revisada'];
        $title = $this->image['title'] ?? 'sem título';

        $message = $this->mail(
            $notifiable,
            $text['assunto'],
            "{$this->actor['name']} {$text['verbo']} sua sugestão na imagem \"{$title}\".",
            'Ver sugestões da imagem',
            "/explore/sugestoes/image/{$this->image['id']}",
        );

        if ($this->reviewNote) {
            // Logo depois do texto principal, antes do botão.
            $message->introLines[] = "Comentário de quem revisou: \"{$this->reviewNote}\"";
        }

        return $message;
    }
}
