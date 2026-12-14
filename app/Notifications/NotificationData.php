<?php

namespace App\Notifications;

use App\Models\Collective;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use Illuminate\Support\Facades\Storage;

/**
 * Cópia dos dados que um aviso mostra, feita no momento da ação.
 *
 * O aviso guarda nomes e títulos, e não só ids: uma imagem excluída some e um título pode mudar,
 * e a campanita e o e-mail continuam com o texto certo. Também evita recarregar modelos na fila.
 */
class NotificationData
{
    /** @return array{id: string, name: string, avatar_url: ?string} */
    public static function actor(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'avatar_url' => $user->avatar_path ? Storage::url($user->avatar_path) : null,
        ];
    }

    /** @return array{id: string, name: string} */
    public static function collective(Collective $collective): array
    {
        return [
            'id' => $collective->id,
            'name' => $collective->name,
        ];
    }

    /** @return array{id: string, title: ?string} */
    public static function image(VRACImage $image): array
    {
        return [
            'id' => $image->id,
            'title' => $image->titles()->value('label'),
        ];
    }
}
