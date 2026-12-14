<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Notificações
 *
 * Preferências de e-mail dos avisos do usuário logado. A campanita mostra todos os avisos;
 * as preferências só decidem o que vai também por e-mail.
 */
class NotificationPreferenceController extends Controller
{
    /**
     * Ver preferências de e-mail
     *
     * Com `email_enabled` desligado, nenhum aviso vai por e-mail. Com ele ligado, `email` diz quais
     * avisos opcionais vão; os demais vão sempre. Sem nada salvo, tudo vem ligado.
     * Os e-mails de verificação de conta e de senha são sempre enviados.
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
     * Só os campos enviados mudam; os outros ficam como estavam.
     *
     * @authenticated
     * @bodyParam email_enabled boolean Receber avisos por e-mail. Example: true
     * @bodyParam email object Avisos opcionais.
     * @bodyParam email.image_comment_created boolean Comentários nas minhas imagens. Example: true
     * @bodyParam email.image_suggestion_created boolean Novas sugestões nas minhas imagens. Example: false
     * @response 200 {"data": {"email_enabled": true, "email": {"image_comment_created": true, "image_suggestion_created": false}}}
     */
    public function update(Request $request): JsonResponse
    {
        $rules = [
            'email_enabled' => ['sometimes', 'boolean'],
            'email' => ['sometimes', 'array:'.implode(',', User::NOTIFICATION_EMAIL_OPTIONS)],
        ];
        foreach (User::NOTIFICATION_EMAIL_OPTIONS as $option) {
            $rules["email.{$option}"] = ['boolean'];
        }
        $validated = $request->validate($rules);

        $user = $request->user();
        $current = $user->notificationPreferences();

        $user->notification_preferences = [
            'email_enabled' => (bool) ($validated['email_enabled'] ?? $current['email_enabled']),
            'email' => array_map('boolval', array_merge($current['email'], $validated['email'] ?? [])),
        ];
        $user->save();

        return response()->json(['data' => $user->notificationPreferences()]);
    }
}
