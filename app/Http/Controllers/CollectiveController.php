<?php

namespace App\Http\Controllers;

use App\Http\Requests\Collective\DeleteCollectiveRequest;
use App\Http\Requests\Collective\StoreCollectiveRequest;
use App\Http\Requests\Collective\UpdateCollectiveRequest;
use App\Http\Resources\CollectiveResource;
use App\Models\Collective;
use App\Notifications\CollectiveDeleted;
use App\Support\UploadedPicture;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * @group Coletivos
 *
 * Criação e gerenciamento de coletivos.
 */
class CollectiveController extends Controller
{
    /**
     * @unauthenticated
     */
    public function index()
    {
        return CollectiveResource::collection(Collective::withCount('members')->paginate());
    }

    public function store(StoreCollectiveRequest $request)
    {
        $collective = new Collective();
        $collective->name = $request->input('name');
        $collective->email = $request->input('email');
        $collective->foundation_date = $request->input('foundation_date');
        $collective->location = $request->input('location');
        $collective->description = $request->input('description');
        $collective->socials = $request->input('socials');

        // Processa o avatar antes de criar o coletivo: um arquivo ilegível não deixa registro pela metade.
        $avatar = $request->hasFile('avatar')
            ? UploadedPicture::avatar($request->file('avatar')->getContent())
            : null;

        $collective->save();

        // Creator becomes admin
        $collective->members()->attach($request->user()->id, ['role' => 'admin']);

        if ($avatar !== null) {
            $filename = 'avatars/collectives/'.$collective->id.'.webp';
            UploadedPicture::storeAvatar($filename, $avatar);

            $collective->avatar_path = $filename;
            $collective->save();
        }

        if ($request->filled('subjects')) {
            $collective->subjects()->sync($request->input('subjects'));
        }

        $collective->load('members', 'subjects');

        return new CollectiveResource($collective);
    }

    /**
     * @unauthenticated
     */
    public function show(Collective $collective)
    {
        $collective->load('members', 'subjects');
        $collective->loadCount('members');

        return new CollectiveResource($collective);
    }

    public function update(UpdateCollectiveRequest $request, Collective $collective)
    {
        if ($request->filled('name')) {
            $collective->name = $request->input('name');
        }
        if ($request->has('email')) {
            $collective->email = $request->input('email');
        }
        if ($request->has('foundation_date')) {
            $collective->foundation_date = $request->input('foundation_date');
        }
        if ($request->has('location')) {
            $collective->location = $request->input('location');
        }
        if ($request->has('description')) {
            $collective->description = $request->input('description');
        }
        if ($request->has('socials')) {
            $collective->socials = $request->input('socials');
        }

        if ($request->hasFile('avatar')) {
            $previousAvatar = $collective->avatar_path;
            $filename = 'avatars/collectives/'.$collective->id.'.webp';

            // Só substitui o avatar anterior depois de processar o novo.
            UploadedPicture::storeAvatar($filename, UploadedPicture::avatar($request->file('avatar')->getContent()));

            $collective->avatar_path = $filename;
        }

        $collective->save();

        if (! empty($previousAvatar) && $previousAvatar !== $collective->avatar_path) {
            Storage::disk('public')->delete($previousAvatar);
        }

        if ($request->has('subjects')) {
            $collective->subjects()->sync($request->input('subjects') ?? []);
        }

        $collective->load('subjects');

        return new CollectiveResource($collective);
    }

    public function destroy(DeleteCollectiveRequest $request, Collective $collective)
    {
        // Todos os membros, menos quem excluiu. A lista é tirada antes de excluir.
        $members = $collective->members()->where('users.id', '!=', $request->user()->id)->get();

        $collective->delete();

        Notification::send($members, new CollectiveDeleted($request->user(), $collective));

        return new CollectiveResource($collective);
    }
}
