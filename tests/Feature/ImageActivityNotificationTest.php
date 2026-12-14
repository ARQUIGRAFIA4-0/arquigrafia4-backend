<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\ImageSuggestion;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use App\Models\VRACore\VRACTitle;
use App\Notifications\ImageCommentCreated;
use App\Notifications\ImageSuggestionCreated;
use App\Notifications\ImageSuggestionReviewed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ImageActivityNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $name = null, array $preferences = null): User
    {
        $user = User::create([
            'name' => $name ?? fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
        ]);

        if ($preferences !== null) {
            $user->notification_preferences = $preferences;
            $user->save();
        }

        return $user;
    }

    private function createImage(User $uploader, string $title = 'Casa Modernista'): VRACImage
    {
        $image = VRACImage::create(['user_id' => $uploader->id]);

        $label = new VRACTitle;
        $label->label = $title;
        $label->pref = true;
        $label->save();
        $image->titles()->sync([$label->id]);

        return $image;
    }

    private function createSuggestion(VRACImage $image, User $author): ImageSuggestion
    {
        $suggestion = new ImageSuggestion;
        $suggestion->id = (string) Str::uuid();
        $suggestion->image_id = $image->id;
        $suggestion->user_id = $author->id;
        $suggestion->status = 'pending';
        $suggestion->payload = ['description' => 'Casa de 1950'];
        $suggestion->save();

        return $suggestion;
    }

    private function types(User $user): array
    {
        return $user->notifications()->pluck('type')->all();
    }

    private function mailsSent(): int
    {
        return count(app('mailer')->getSymfonyTransport()->messages());
    }

    // --- sugestão nova ---

    public function test_uploader_is_told_about_a_new_suggestion(): void
    {
        [$uploader, $author] = [$this->createUser(), $this->createUser('Bruno')];
        $image = $this->createImage($uploader);

        Passport::actingAs($author);
        $response = $this->postJson("/api/images/{$image->id}/suggestions", ['payload' => ['description' => 'Casa de 1950']])
            ->assertCreated();

        $notification = $uploader->notifications()->sole();
        $this->assertSame('image_suggestion.created', $notification->type);
        $this->assertSame('Bruno', $notification->data['actor']['name']);
        $this->assertSame(['id' => $image->id, 'title' => 'Casa Modernista'], $notification->data['image']);
        $this->assertSame(
            ['id' => $response->json('suggestion.id'), 'status' => 'pending'],
            $notification->data['suggestion']
        );
        $this->assertSame([], $this->types($author));
        $this->assertSame(1, $this->mailsSent());
    }

    public function test_suggesting_on_your_own_image_notifies_nobody(): void
    {
        $uploader = $this->createUser();
        $image = $this->createImage($uploader);

        Passport::actingAs($uploader);
        $this->postJson("/api/images/{$image->id}/suggestions", ['payload' => ['description' => 'Casa de 1950']])
            ->assertCreated();

        $this->assertSame([], $this->types($uploader));
    }

    public function test_suggestion_email_can_be_turned_off_on_its_own(): void
    {
        $uploader = $this->createUser(null, ['email' => ['image_suggestion_created' => false]]);
        $author = $this->createUser();
        $image = $this->createImage($uploader);

        Passport::actingAs($author);
        $this->postJson("/api/images/{$image->id}/suggestions", ['payload' => ['description' => 'Casa de 1950']])
            ->assertCreated();

        $this->assertSame(['image_suggestion.created'], $this->types($uploader));
        $this->assertSame(0, $this->mailsSent());
    }

    // --- sugestão revisada ---

    public function test_author_is_told_when_the_suggestion_is_accepted(): void
    {
        [$uploader, $author] = [$this->createUser('Ana'), $this->createUser()];
        $image = $this->createImage($uploader);
        $suggestion = $this->createSuggestion($image, $author);

        Passport::actingAs($uploader);
        $this->postJson("/api/image-suggestions/{$suggestion->id}/accept", ['review_note' => 'Obrigada!'])
            ->assertOk();

        $notification = $author->notifications()->sole();
        $this->assertSame('image_suggestion.reviewed', $notification->type);
        $this->assertSame('Ana', $notification->data['actor']['name']);
        $this->assertSame(['id' => $suggestion->id, 'status' => 'accepted'], $notification->data['suggestion']);
        $this->assertSame('Obrigada!', $notification->data['review_note']);
        $this->assertSame([], $this->types($uploader));
        $this->assertSame(1, $this->mailsSent());
    }

    public function test_a_partial_acceptance_is_reported_as_partial(): void
    {
        [$uploader, $author] = [$this->createUser(), $this->createUser()];
        $image = $this->createImage($uploader);
        $suggestion = $this->createSuggestion($image, $author);
        $suggestion->payload = ['description' => 'Casa de 1950', 'tombo' => 'T-1'];
        $suggestion->save();

        Passport::actingAs($uploader);
        $this->postJson("/api/image-suggestions/{$suggestion->id}/accept", ['accepted_fields' => ['description']])
            ->assertOk();

        $this->assertSame('partially_accepted', $author->notifications()->sole()->data['suggestion']['status']);
    }

    public function test_author_is_told_when_the_suggestion_is_rejected(): void
    {
        [$uploader, $author] = [$this->createUser(), $this->createUser()];
        $image = $this->createImage($uploader);
        $suggestion = $this->createSuggestion($image, $author);

        Passport::actingAs($uploader);
        $this->postJson("/api/image-suggestions/{$suggestion->id}/reject")->assertOk();

        $notification = $author->notifications()->sole();
        $this->assertSame('image_suggestion.reviewed', $notification->type);
        $this->assertSame('rejected', $notification->data['suggestion']['status']);
        $this->assertNull($notification->data['review_note']);
    }

    public function test_a_failed_review_notifies_nobody(): void
    {
        [$uploader, $author, $stranger] = [$this->createUser(), $this->createUser(), $this->createUser()];
        $image = $this->createImage($uploader);
        $suggestion = $this->createSuggestion($image, $author);

        Passport::actingAs($stranger);
        $this->postJson("/api/image-suggestions/{$suggestion->id}/reject")->assertForbidden();

        $this->assertSame([], $this->types($author));
    }

    public function test_reviewing_your_own_suggestion_notifies_nobody(): void
    {
        $uploader = $this->createUser();
        $image = $this->createImage($uploader);
        $suggestion = $this->createSuggestion($image, $uploader);

        Passport::actingAs($uploader);
        $this->postJson("/api/image-suggestions/{$suggestion->id}/reject")->assertOk();

        $this->assertSame([], $this->types($uploader));
    }

    // --- comentário ---

    public function test_uploader_is_told_about_a_new_comment(): void
    {
        [$uploader, $author] = [$this->createUser(), $this->createUser('Bruno')];
        $image = $this->createImage($uploader);

        Passport::actingAs($author);
        $response = $this->postJson('/api/comments', ['image_id' => $image->id, 'content' => 'Que casa linda!'])
            ->assertCreated();

        $notification = $uploader->notifications()->sole();
        $this->assertSame('image_comment.created', $notification->type);
        $this->assertSame('Bruno', $notification->data['actor']['name']);
        $this->assertSame(['id' => $image->id, 'title' => 'Casa Modernista'], $notification->data['image']);
        $this->assertSame('Que casa linda!', $notification->data['comment']['excerpt']);
        $this->assertNotNull($notification->data['comment']['id']);
        $this->assertSame([], $this->types($author));
        $this->assertSame(1, $this->mailsSent());
    }

    public function test_a_reply_also_notifies_the_uploader(): void
    {
        [$uploader, $author] = [$this->createUser(), $this->createUser()];
        $image = $this->createImage($uploader);
        $parent = Comment::create(['user_id' => $author->id, 'image_id' => $image->id, 'content' => 'Primeiro']);

        Passport::actingAs($author);
        $this->postJson('/api/comments', ['image_id' => $image->id, 'content' => 'Resposta', 'parent_id' => $parent->id])
            ->assertCreated();

        $this->assertSame(['image_comment.created'], $this->types($uploader));
    }

    public function test_commenting_on_your_own_image_notifies_nobody(): void
    {
        $uploader = $this->createUser();
        $image = $this->createImage($uploader);

        Passport::actingAs($uploader);
        $this->postJson('/api/comments', ['image_id' => $image->id, 'content' => 'Minha foto'])->assertCreated();

        $this->assertSame([], $this->types($uploader));
    }

    public function test_a_long_comment_is_shortened_in_the_notification(): void
    {
        [$uploader, $author] = [$this->createUser(), $this->createUser()];
        $image = $this->createImage($uploader);

        Passport::actingAs($author);
        $this->postJson('/api/comments', ['image_id' => $image->id, 'content' => str_repeat('palavra ', 200)])
            ->assertCreated();

        $excerpt = $uploader->notifications()->sole()->data['comment']['excerpt'];
        $this->assertLessThanOrEqual(143, mb_strlen($excerpt));
        $this->assertStringEndsWith('...', $excerpt);
    }

    public function test_comment_email_can_be_turned_off_on_its_own(): void
    {
        $uploader = $this->createUser(null, ['email' => ['image_comment_created' => false]]);
        $author = $this->createUser();
        $image = $this->createImage($uploader);

        Passport::actingAs($author);
        $this->postJson('/api/comments', ['image_id' => $image->id, 'content' => 'Que casa linda!'])->assertCreated();

        $this->assertSame(['image_comment.created'], $this->types($uploader));
        $this->assertSame(0, $this->mailsSent());
    }

    public function test_the_comment_option_does_not_silence_suggestions(): void
    {
        $uploader = $this->createUser(null, ['email' => ['image_comment_created' => false]]);
        $author = $this->createUser();
        $image = $this->createImage($uploader);

        Passport::actingAs($author);
        $this->postJson("/api/images/{$image->id}/suggestions", ['payload' => ['description' => 'Casa de 1950']])
            ->assertCreated();

        $this->assertSame(1, $this->mailsSent());
    }

    // --- e-mails ---

    public function test_the_emails_are_built_safely_and_have_no_gendered_wording(): void
    {
        $actor = $this->createUser('Bruno [clique](http://mau.example)');
        $user = $this->createUser('Ana');
        $image = $this->createImage($user);
        $suggestion = $this->createSuggestion($image, $actor);
        $comment = Comment::create(['user_id' => $actor->id, 'image_id' => $image->id, 'content' => "Veja [aqui](http://mau.example)\n**já**"]);

        $reviewed = [];
        foreach (['accepted', 'partially_accepted', 'rejected'] as $status) {
            $suggestion->status = $status;
            $suggestion->review_note = 'Foi [útil](http://mau.example)';
            $reviewed[] = new ImageSuggestionReviewed($actor, $image, $suggestion);
        }

        $mails = [
            new ImageSuggestionCreated($actor, $image, $suggestion),
            new ImageCommentCreated($actor, $image, $comment),
            ...$reviewed,
        ];

        foreach ($mails as $notification) {
            $mail = $notification->toMail($user);
            $html = (string) $mail->render();

            $this->assertStringContainsString('Olá, Ana!', $html);
            $this->assertStringContainsString('Bruno', $html);
            $this->assertStringNotContainsString('(a)', $html.$mail->subject);
            $this->assertStringNotContainsString('href="http://mau.example"', $html);
        }
    }
}
