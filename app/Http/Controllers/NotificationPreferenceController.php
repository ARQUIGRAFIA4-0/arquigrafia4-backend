<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Notificações
 *
 * Preferências de e-mail das notificações do usuário logado. A central do
 * site mostra todos os avisos; as preferências só decidem o que vai também
 * por e-mail.
 */
class NotificationPreferenceController extends Controller
{
    /**
     * Ver preferências de e-mail
     *
     * `email_enabled` desligado: nenhum aviso vai por e-mail. Com ele ligado,
     * `email` diz quais avisos opcionais vão; os outros vão sempre.
     *
     * @authenticated
     * @response 200 {"data": {"email_enabled": true, "email": {"image_comment_created": true, "image_suggestion_created": true}}}
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->notificationPreferences()]);
    }

    /**
     * Salvar preferências de e-mail
     *
     * @authenticated
     * @bodyParam email_enabled boolean required Receber notificações por e-mail. Example: true
     * @bodyParam email object required Avisos opcionais.
     * @bodyParam email.image_comment_created boolean required Comentários nas minhas imagens. Example: true
     * @bodyParam email.image_suggestion_created boolean required Novas sugestões nas minhas imagens. Example: false
     * @response 200 {"data": {"email_enabled": true, "email": {"image_comment_created": true, "image_suggestion_created": false}}}
     */
    public function update(Request $request): JsonResponse
    {
        $rules = [
            'email_enabled' => ['required', 'boolean'],
            'email' => ['required', 'array:' . implode(',', User::NOTIFICATION_EMAIL_OPTIONS)],
        ];
        foreach (User::NOTIFICATION_EMAIL_OPTIONS as $option) {
            $rules["email.{$option}"] = ['required', 'boolean'];
        }
        $validated = $request->validate($rules);

        $user = $request->user();
        $user->notification_preferences = [
            'email_enabled' => (bool) $validated['email_enabled'],
            'email' => array_map(fn ($value) => (bool) $value, $validated['email']),
        ];
        $user->save();

        return response()->json(['data' => $user->notificationPreferences()]);
    }
}
