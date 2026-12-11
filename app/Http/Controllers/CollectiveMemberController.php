<?php

namespace App\Http\Controllers;

use App\Http\Requests\Collective\RemoveMemberRequest;
use App\Http\Requests\Collective\UpdateMemberRequest;
use App\Http\Resources\CollectiveResource;
use App\Models\Collective;
use App\Models\User;
use App\Notifications\CollectiveMemberRemoved;
use App\Notifications\CollectiveMemberRoleChanged;

/**
 * @group Membros de Coletivos
 *
 * Listagem, atualização e remoção de membros de coletivos.
 */
class CollectiveMemberController extends Controller
{
    public function index(Collective $collective)
    {
        if (!$collective->isMember(request()->user())) {
            abort(403);
        }

        $collective->load('members');

        return new CollectiveResource($collective);
    }

    public function update(UpdateMemberRequest $request, Collective $collective, User $user)
    {
        if (!$collective->isMember($user)) {
            abort(404);
        }

        // Prevent demoting the last admin
        if ($request->input('role') === 'member' && $collective->isAdmin($user)) {
            if ($collective->admins()->count() <= 1) {
                abort(422, 'O coletivo deve ter pelo menos um admin.');
            }
        }

        $previousRole = $collective->members()->where('user_id', $user->id)->first()->pivot->role;
        $newRole = $request->input('role');

        $collective->members()->updateExistingPivot($user->id, [
            'role' => $newRole,
        ]);

        // Promovido ou rebaixado: avisa o membro, se a função mudou de fato e
        // não foi ele mesmo quem mudou (um admin pode rebaixar a si mesmo).
        if ($previousRole !== $newRole && $request->user()->id !== $user->id) {
            $user->notify(new CollectiveMemberRoleChanged($request->user(), $collective, $newRole));
        }

        $collective->load('members');

        return new CollectiveResource($collective);
    }

    public function destroy(RemoveMemberRequest $request, Collective $collective, User $user)
    {
        if (!$collective->isMember($user)) {
            abort(404);
        }

        // Prevent removing the last admin
        if ($collective->isAdmin($user) && $collective->admins()->count() <= 1) {
            abort(422, 'O coletivo deve ter pelo menos um admin.');
        }

        $collective->members()->detach($user->id);

        // A mesma rota serve para sair do coletivo: só é "removido" quando
        // outra pessoa (um admin) fez a ação.
        if ($request->user()->id !== $user->id) {
            $user->notify(new CollectiveMemberRemoved($request->user(), $collective));
        }

        $collective->load('members');

        return new CollectiveResource($collective);
    }
}
