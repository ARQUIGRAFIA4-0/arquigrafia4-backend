<?php

namespace App\Http\Controllers;

use App\Models\ImageSuggestion;
use App\Models\User;
use App\Notifications\ImageSuggestionCreated;
use App\Notifications\ImageSuggestionReviewed;
use App\Models\VRACore\VRACImage;
use App\Models\VRACore\VRACSubject;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Actions\Images\ApplyImageChangesAction;
use App\Http\Resources\ImageResource;
use App\Http\Resources\ImageSuggestionResource;
use App\Support\ImageUpdateRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ImageSuggestionController extends Controller
{

    public function index(Request $request)
    {
        $query = ImageSuggestion::with(['image', 'user', 'reviewer']);

        if ($request->filled('image_id')) {
            $query->where('image_id', $request->input('image_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $suggestions = $query->latest()->paginate(20);

        $subjectIds = collect($suggestions->items())
            ->flatMap(fn($s) => $s->payload['subjects'] ?? [])
            ->unique()
            ->values();

        $subjects = VRACSubject::whereIn('id', $subjectIds)
            ->get(['id', 'term', 'type', 'vocab', 'ref_id', 'source'])
            ->keyBy('id');

        $suggestions->getCollection()->transform(function ($suggestion) use ($subjects) {
            $payload = $suggestion->payload ?? [];

            if (!empty($payload['subjects'])) {
                $payload['subjects'] = collect($payload['subjects'])
                    ->map(fn($id) => $subjects->get($id))
                    ->filter()
                    ->values();
            }

            $suggestion->payload = $payload;
            return $suggestion;
        });

        return ImageSuggestionResource::collection($suggestions);
    }
    /**
     * Create image suggestion
     *
     * @group Image Suggestions
     * @authenticated
     *
     * @bodyParam payload object required Suggested changes.
     */
    public function store(Request $request, VRACImage $image)
    {
        $request->validate([
            'payload' => ['required', 'array'],
            'payload.license' => ['prohibited'],
        ]);

        $suggestion = new ImageSuggestion();
        $suggestion->id = (string) Str::uuid();
        $suggestion->image_id = $image->id;
        $suggestion->user_id = $request->user()->id;
        $suggestion->status = 'pending';
        $suggestion->payload = $request->input('payload');
        $suggestion->save();

        // Avisa quem enviou a imagem (não quando a pessoa sugere na própria imagem).
        $owner = $image->user;
        if ($owner && $owner->id !== $request->user()->id) {
            $owner->notify(new ImageSuggestionCreated($request->user(), $image, $suggestion));
        }

        return response()->json([
            'suggestion' => $suggestion,
        ], 201);
    }
    /**
     * Get image suggestion
     *
     * @group Image Suggestions
     * @unauthenticated
     */
    public function show(ImageSuggestion $imageSuggestion)
    {
        $imageSuggestion->load(['image', 'user', 'reviewer']);

        $payload = $imageSuggestion->payload ?? [];

        if (!empty($payload['subjects'])) {
            $subjectIds = collect($payload['subjects'])->unique()->values();

            $subjects = VRACSubject::whereIn('id', $subjectIds)
                ->get(['id', 'term', 'type', 'vocab', 'ref_id', 'source'])
                ->keyBy('id');

            $payload['subjects'] = collect($payload['subjects'])
                ->map(fn($id) => $subjects->get($id))
                ->filter()
                ->values();

            $imageSuggestion->payload = $payload;
        }

        return new ImageSuggestionResource($imageSuggestion);
    }
    /**
     * Update image suggestion
     *
     * @group Image Suggestions
     * @authenticated
     *
     * @bodyParam payload object required Suggested changes.
     */
    public function update(Request $request, ImageSuggestion $imageSuggestion)
    {
        if ($imageSuggestion->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($imageSuggestion->status !== 'pending') {
            return response()->json([
                'message' => 'Apenas sugestões pendentes podem ser editadas.',
            ], 422);
        }

        $request->validate([
            'payload' => ['required', 'array'],
            'payload.license' => ['prohibited'],
        ]);

        $imageSuggestion->payload = $request->input('payload');
        $imageSuggestion->save();

        return response()->json([
            'suggestion' => $imageSuggestion,
        ]);
    }
    /**
     * Delete image suggestion
     *
     * @group Image Suggestions
     * @authenticated
     */
    public function destroy(Request $request, ImageSuggestion $imageSuggestion)
    {
        if ($imageSuggestion->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($imageSuggestion->status !== 'pending') {
            return response()->json([
                'message' => 'Apenas sugestões pendentes podem ser excluídas.',
            ], 422);
        }

        $imageSuggestion->delete();

        return response()->json([
            'suggestion' => $imageSuggestion,
        ]);
    }
    /**
     * Accept image suggestion
     *
     * @group Image Suggestions
     * @authenticated
     *
     * @bodyParam accepted_fields array Optional fields to accept.
     * @bodyParam review_note string Optional review note.
     */
    public function accept(
        Request $request,
        ImageSuggestion $imageSuggestion,
        ApplyImageChangesAction $applyImageChanges
    ) {
        $request->validate([
            'accepted_fields' => ['nullable', 'array'],
            'accepted_fields.*' => ['string'],
            'review_note' => ['nullable', 'string'],
        ]);

        if ($imageSuggestion->status !== 'pending') {
            return response()->json([
                'message' => 'A sugestão já foi revisada.',
            ], 422);
        }

        $image = $imageSuggestion->image;

        if ($request->user()->id !== $image->user_id) {
            abort(403);
        }

        $originalPayload = $imageSuggestion->payload ?? [];
        $payloadToApply = $originalPayload;

        $acceptedFields = $request->input('accepted_fields');

        if (! empty($acceptedFields)) {
            $payloadToApply = array_intersect_key(
                $originalPayload,
                array_flip($acceptedFields)
            );
        }

        $validated = Validator::make(
            $payloadToApply,
            ImageUpdateRules::rules()
        )->validate();

        $updatedImage = null;

        DB::transaction(function () use (
            $request,
            $imageSuggestion,
            $image,
            $validated,
            $applyImageChanges,
            $originalPayload,
            $payloadToApply,
            &$updatedImage
        ) {
            $updatedImage = $applyImageChanges->execute($image, $validated);

            $acceptedAll = count($payloadToApply) === count($originalPayload);

            $imageSuggestion->status = $acceptedAll ? 'accepted' : 'partially_accepted';
            $imageSuggestion->reviewed_by = $request->user()->id;
            $imageSuggestion->reviewed_at = now();
            $imageSuggestion->review_note = $request->input('review_note');
            $imageSuggestion->save();
        });

        $this->notifySuggester($request->user(), $image, $imageSuggestion);

        return response()->json([
            'message' => 'Sugestão revisada com sucesso.',
            'suggestion' => $imageSuggestion->fresh(['image', 'user', 'reviewer']),
            'image' => new ImageResource($updatedImage),
        ]);
    }
    /**
     * Reject image suggestion
     *
     * @group Image Suggestions
     * @authenticated
     *
     * @bodyParam review_note string Optional review note.
     */
    public function reject(Request $request, ImageSuggestion $imageSuggestion)
    {
        $request->validate([
            'review_note' => ['nullable', 'string'],
        ]);

        if ($imageSuggestion->status !== 'pending') {
            return response()->json([
                'message' => 'A sugestão já foi revisada.',
            ], 422);
        }

        $image = $imageSuggestion->image;

        if ($request->user()->id !== $image->user_id) {
            abort(403);
        }

        $imageSuggestion->status = 'rejected';
        $imageSuggestion->reviewed_by = $request->user()->id;
        $imageSuggestion->reviewed_at = now();
        $imageSuggestion->review_note = $request->input('review_note');
        $imageSuggestion->save();

        $this->notifySuggester($request->user(), $image, $imageSuggestion);

        return response()->json([
            'message' => 'Sugestão rejeitada com sucesso.',
            'suggestion' => $imageSuggestion->fresh(['image', 'user', 'reviewer']),
        ]);
    }

    /**
     * Avisa quem fez a sugestão que ela foi aceita, aceita em parte ou recusada
     * (não quando a pessoa revisou a própria sugestão).
     */
    private function notifySuggester(User $reviewer, VRACImage $image, ImageSuggestion $suggestion): void
    {
        $suggester = $suggestion->user;

        if ($suggester && $suggester->id !== $reviewer->id) {
            $suggester->notify(new ImageSuggestionReviewed($reviewer, $image, $suggestion));
        }
    }
}
