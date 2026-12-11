<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens,
        SoftDeletes,
        HasUuids,
        Notifiable;

    /**
     * The attributes that are mass assignable.
     * @var array<int, string>
     */
    protected $fillable = [
        'id',
        'name',
        'email',
        'email_verified_at',
        'password',
        'legacy_id',
        'avatar_path',
        'notification_preferences',
        'created_at',
        'updated_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        // O e-mail é um dado privado: só o próprio usuário o recebe (GET /api/me).
        'email',
        'email_verified_at',
        // Só o próprio usuário vê, por GET /api/me/notification-preferences.
        'notification_preferences',
    ];

    /**
     * Avisos que a pessoa pode desligar um a um no e-mail. Os demais não têm
     * opção: chegam sempre que o e-mail estiver ligado (`email_enabled`).
     */
    public const NOTIFICATION_EMAIL_OPTIONS = [
        'image_comment_created',
        'image_suggestion_created',
    ];

    /**
     * Get the attributes that should be cast.
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'string',
            'name' => 'string',
            'email' => 'string',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'legacy_id' => 'integer',
            'avatar_path' => 'string',
            'notification_preferences' => 'array',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (User $user) {
            if ($user->avatar_path) {
                Storage::disk('public')->delete($user->avatar_path);
            }
        });
    }

    // relationships

    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(Image::class);
    }

    public function collectives(): BelongsToMany
    {
        return $this->belongsToMany(Collective::class)->withPivot('role')->withTimestamps();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    // notificações

    /**
     * Preferências de e-mail completas: o que foi salvo, e o padrão (ligado)
     * no que não foi.
     *
     * @return array{email_enabled: bool, email: array<string, bool>}
     */
    public function notificationPreferences(): array
    {
        $saved = $this->notification_preferences ?? [];

        $email = [];
        foreach (self::NOTIFICATION_EMAIL_OPTIONS as $option) {
            $email[$option] = (bool) ($saved['email'][$option] ?? true);
        }

        return [
            'email_enabled' => (bool) ($saved['email_enabled'] ?? true),
            'email' => $email,
        ];
    }

    /**
     * Se um aviso deve ir também por e-mail. `$option` é a chave de
     * NOTIFICATION_EMAIL_OPTIONS; nulo para os avisos sem opção, que só
     * dependem do e-mail estar ligado.
     */
    public function wantsNotificationEmail(?string $option = null): bool
    {
        $preferences = $this->notificationPreferences();

        if (! $preferences['email_enabled']) {
            return false;
        }

        return $option === null || ($preferences['email'][$option] ?? true);
    }
}
