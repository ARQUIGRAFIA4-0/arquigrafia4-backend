<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * Para quem enviou a imagem: alguém comentou nela (comentário novo ou resposta).
 */
class ImageCommentCreated extends SiteNotification
{
    protected const EMAIL_OPTION = 'image_comment_created';

    private const EXCERPT_LENGTH = 140;

    private array $actor;

    private array $image;

    private array $comment;

    public function __construct(User $author, VRACImage $image, Comment $comment)
    {
        parent::__construct();

        $this->actor = NotificationData::actor($author);
        $this->image = NotificationData::image($image);
        $this->comment = [
            'id' => $comment->id,
            'excerpt' => Str::limit(trim(preg_replace('/\s+/u', ' ', $comment->content)), self::EXCERPT_LENGTH),
        ];
    }

    public function databaseType(object $notifiable): string
    {
        return 'image_comment.created';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'actor' => $this->actor,
            'image' => $this->image,
            'comment' => $this->comment,
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $title = $this->plain($this->image['title'] ?? 'sem título');

        return $this->message($notifiable, 'Novo comentário na sua imagem')
            ->line($this->plain($this->actor['name'])." comentou na sua imagem “{$title}”:")
            ->line('> '.$this->plain($this->comment['excerpt']))
            ->action('Ver o comentário', $this->siteUrl("explore/comentarios/image/{$this->image['id']}"));
    }
}
