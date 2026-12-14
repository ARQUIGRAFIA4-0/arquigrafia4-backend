<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Notificações
 *
 * Campanita do usuário logado: listar os avisos e marcá-los como lidos.
 * Os avisos são criados pelo próprio sistema (coletivos, sugestões, comentários), não por esta API.
 */
class NotificationController extends Controller
{
    /**
     * Listar notificações
     *
     * Mais recentes primeiro, 20 por página. `unread_count` é o total de não lidas (de todas as
     * páginas), para o contador da campanita.
     *
     * Tipos (`type`) e o que vem em `data`:
     * - collective_join_request.created / collective_join_request.reviewed: actor, collective, join_request {id, status}
     *
     * `actor` = {id, name, avatar_url}; `image` = {id, title}; `collective` = {id, name}.
     *
     * @authenticated
     * @queryParam page integer Página. Example: 1
     * @response 200 {"data": [{"id": "9d5c0f6e-0000-0000-0000-000000000000", "type": "collective_join_request.created", "data": {"actor": {"id": "...", "name": "Bruno", "avatar_url": null}, "collective": {"id": "...", "name": "Coletivo X"}, "join_request": {"id": "...", "status": "pending"}}, "read_at": null, "created_at": "2026-12-14T12:00:00.000000Z"}], "unread_count": 1, "meta": {"current_page": 1, "last_page": 1, "per_page": 20, "total": 1}}
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $page = $user->notifications()->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn ($notification) => [
                'id' => $notification->id,
                'type' => $notification->type,
                'data' => $notification->data,
                'read_at' => $notification->read_at,
                'created_at' => $notification->created_at,
            ]),
            'unread_count' => $user->unreadNotifications()->count(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * Marcar uma notificação como lida
     *
     * @authenticated
     * @urlParam notification required O id da notificação. Example: 9d5c0f6e-0000-0000-0000-000000000000
     * @response 200 {"unread_count": 0}
     * @response 404 Notificação não encontrada (ou de outro usuário)
     */
    public function markAsRead(Request $request, string $notification): JsonResponse
    {
        $user = $request->user();
        $user->notifications()->findOrFail($notification)->markAsRead();

        return response()->json(['unread_count' => $user->unreadNotifications()->count()]);
    }

    /**
     * Marcar todas como lidas
     *
     * @authenticated
     * @response 200 {"unread_count": 0}
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread_count' => 0]);
    }
}
