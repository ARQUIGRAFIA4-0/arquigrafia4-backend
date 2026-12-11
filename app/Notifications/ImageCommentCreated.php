<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/** Novo comentário numa imagem → quem enviou a imagem. Pode ser desligado no e-mail. */
class ImageCommentCreated extends ArquigrafiaNotification
{
    protected const EMAIL_OPTION = 'image_comment_created';

    private array $actor;
    private array $image;
    private array $comment;
    private string $excerpt;

    public function __construct(User $actor, VRACImage $image, Comment $comment)
    {
        parent::__construct();
        $this->actor = NotificationData::actor($actor);
        $this->image = NotificationData::image($image);
        $this->comment = ['id' => $comment->id];
        $this->excerpt = Str::limit((string) $comment->content, 200);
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

    public function toMail(object $notifiable): MailMessage
    {
        $title = $this->image['title'] ?? 'sem título';

        $message = $this->mail(
            $notifiable,
            'Novo comentário na sua imagem',
            "{$this->actor['name']} comentou na sua imagem \"{$title}\":",
            'Ver comentário',
            "/explore/comentarios/image/{$this->image['id']}",
        );
        $message->introLines[] = "\"{$this->excerpt}\"";

        return $message;
    }
}
