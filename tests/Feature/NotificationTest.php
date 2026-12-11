<?php

namespace Tests\Feature;

use App\Models\Collective;
use App\Models\Comment;
use App\Models\ImageSuggestion;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use App\Notifications\CollectiveJoinRequestCreated;
use App\Notifications\ImageCommentCreated;
use App\Notifications\ImageSuggestionReviewed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Central de notificações: quem recebe cada aviso, quando o e-mail vai, e a
 * API da central e das preferências.
 */
class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
        ], $attributes));
    }

    private function createCollective(User $admin): Collective
    {
        $collective = Collective::create(['name' => 'Coletivo Teste', 'bio' => 'bio']);
        $collective->members()->attach($admin->id, ['role' => 'admin']);

        return $collective;
    }

    private function createImage(User $owner, ?Collective $collective = null): VRACImage
    {
        return VRACImage::create([
            'user_id' => $owner->id,
            'collective_id' => $collective?->id,
        ]);
    }

    private function createSuggestion(VRACImage $image, User $suggester, array $payload): ImageSuggestion
    {
        $suggestion = new ImageSuggestion();
        $suggestion->id = (string) Str::uuid();
        $suggestion->image_id = $image->id;
        $suggestion->user_id = $suggester->id;
        $suggestion->status = 'pending';
        $suggestion->payload = $payload;
        $suggestion->save();

        return $suggestion;
    }

    // --- Sugestões ---

    public function test_new_suggestion_notifies_image_owner(): void
    {
        $owner = $this->createUser();
        $suggester = $this->createUser(['name' => 'Rafa']);
        $image = $this->createImage($owner);

        Passport::actingAs($suggester);
        $this->postJson("/api/images/{$image->id}/suggestions", ['payload' => ['tombo' => '123']])
            ->assertStatus(201);

        $notification = $owner->notifications()->sole();
        $this->assertSame('image_suggestion.created', $notification->type);
        $this->assertSame('Rafa', $notification->data['actor']['name']);
        $this->assertSame($image->id, $notification->data['image']['id']);
        $this->assertSame('pending', $notification->data['suggestion']['status']);
        $this->assertCount(0, $suggester->notifications);
    }

    public function test_suggestion_on_own_image_does_not_notify(): void
    {
        $owner = $this->createUser();
        $image = $this->createImage($owner);

        Passport::actingAs($owner);
        $this->postJson("/api/images/{$image->id}/suggestions", ['payload' => ['tombo' => '123']])
            ->assertStatus(201);

        $this->assertCount(0, $owner->notifications);
    }

    public function test_partially_accepted_suggestion_notifies_suggester(): void
    {
        $owner = $this->createUser();
        $suggester = $this->createUser();
        $image = $this->createImage($owner);
        $suggestion = $this->createSuggestion($image, $suggester, ['tombo' => '123', 'description' => 'Nova descrição']);

        Passport::actingAs($owner);
        $this->postJson("/api/image-suggestions/{$suggestion->id}/accept", ['accepted_fields' => ['tombo']])
            ->assertOk();

        $notification = $suggester->notifications()->sole();
        $this->assertSame('image_suggestion.reviewed', $notification->type);
        $this->assertSame('partially_accepted', $notification->data['suggestion']['status']);
        $this->assertSame($owner->id, $notification->data['actor']['id']);
    }

    public function test_rejected_suggestion_notifies_suggester(): void
    {
        $owner = $this->createUser();
        $suggester = $this->createUser();
        $image = $this->createImage($owner);
        $suggestion = $this->createSuggestion($image, $suggester, ['tombo' => '123']);

        Passport::actingAs($owner);
        $this->postJson("/api/image-suggestions/{$suggestion->id}/reject")->assertOk();

        $this->assertSame('rejected', $suggester->notifications()->sole()->data['suggestion']['status']);
    }

    // --- Comentários ---

    public function test_comment_notifies_image_owner_but_not_own_comment(): void
    {
        $owner = $this->createUser();
        $visitor = $this->createUser();
        $image = $this->createImage($owner);

        Passport::actingAs($visitor);
        $this->postJson('/api/comments', ['image_id' => $image->id, 'content' => 'Que foto!'])
            ->assertStatus(201);

        Passport::actingAs($owner);
        $this->postJson('/api/comments', ['image_id' => $image->id, 'content' => 'Obrigado!'])
            ->assertStatus(201);

        $notification = $owner->notifications()->sole();
        $this->assertSame('image_comment.created', $notification->type);
        $this->assertSame($visitor->id, $notification->data['actor']['id']);
        $this->assertSame(Comment::where('user_id', $visitor->id)->value('id'), $notification->data['comment']['id']);
    }

    // --- Imagem excluída ---

    public function test_image_deleted_by_other_member_notifies_owner(): void
    {
        Storage::fake('public');
        $admin = $this->createUser(['name' => 'Admin']);
        $owner = $this->createUser();
        $collective = $this->createCollective($admin);
        $collective->members()->attach($owner->id, ['role' => 'member']);
        $image = $this->createImage($owner, $collective);

        Passport::actingAs($admin);
        $this->deleteJson("/api/images/{$image->id}")->assertOk();

        $notification = $owner->notifications()->sole();
        $this->assertSame('image.deleted', $notification->type);
        $this->assertSame($image->id, $notification->data['image']['id']);
        $this->assertSame('Coletivo Teste', $notification->data['collective']['name']);
    }

    public function test_owner_deleting_own_image_does_not_notify(): void
    {
        Storage::fake('public');
        $owner = $this->createUser();
        $image = $this->createImage($owner);

        Passport::actingAs($owner);
        $this->deleteJson("/api/images/{$image->id}")->assertOk();

        $this->assertCount(0, $owner->notifications);
    }

    // --- Pedidos para participar ---

    public function test_join_request_notifies_all_admins(): void
    {
        $admin = $this->createUser();
        $otherAdmin = $this->createUser();
        $member = $this->createUser();
        $requester = $this->createUser();
        $collective = $this->createCollective($admin);
        $collective->members()->attach($otherAdmin->id, ['role' => 'admin']);
        $collective->members()->attach($member->id, ['role' => 'member']);

        Passport::actingAs($requester);
        $this->postJson("/api/collectives/{$collective->id}/join-requests")->assertStatus(201);

        foreach ([$admin, $otherAdmin] as $recipient) {
            $notification = $recipient->notifications()->sole();
            $this->assertSame('collective_join_request.created', $notification->type);
            $this->assertSame($requester->id, $notification->data['actor']['id']);
            $this->assertSame($collective->id, $notification->data['collective']['id']);
        }
        $this->assertCount(0, $member->notifications);
    }

    public function test_join_request_answer_notifies_requester(): void
    {
        $admin = $this->createUser();
        $requester = $this->createUser();
        $collective = $this->createCollective($admin);

        Passport::actingAs($requester);
        $this->postJson("/api/collectives/{$collective->id}/join-requests")->assertStatus(201);

        Passport::actingAs($admin);
        $this->putJson("/api/collectives/{$collective->id}/join-requests/{$requester->id}", ['action' => 'reject'])
            ->assertOk();

        $notification = $requester->notifications()->sole();
        $this->assertSame('collective_join_request.reviewed', $notification->type);
        $this->assertSame('rejected', $notification->data['join_request']['status']);
    }

    // --- Membros ---

    public function test_promotion_and_demotion_notify_member(): void
    {
        $admin = $this->createUser();
        $member = $this->createUser();
        $collective = $this->createCollective($admin);
        $collective->members()->attach($member->id, ['role' => 'member']);

        Passport::actingAs($admin);
        $this->putJson("/api/collectives/{$collective->id}/members/{$member->id}", ['role' => 'admin'])->assertOk();
        $this->putJson("/api/collectives/{$collective->id}/members/{$member->id}", ['role' => 'member'])->assertOk();
        // Sem mudança de função: sem aviso.
        $this->putJson("/api/collectives/{$collective->id}/members/{$member->id}", ['role' => 'member'])->assertOk();

        $this->assertEqualsCanonicalizing(
            ['collective_member.promoted', 'collective_member.demoted'],
            $member->notifications()->pluck('type')->all(),
        );
    }

    public function test_admin_demoting_self_is_not_notified(): void
    {
        $admin = $this->createUser();
        $otherAdmin = $this->createUser();
        $collective = $this->createCollective($admin);
        $collective->members()->attach($otherAdmin->id, ['role' => 'admin']);

        Passport::actingAs($admin);
        $this->putJson("/api/collectives/{$collective->id}/members/{$admin->id}", ['role' => 'member'])->assertOk();

        $this->assertCount(0, $admin->notifications);
    }

    public function test_removed_member_is_notified_but_leaving_is_not(): void
    {
        $admin = $this->createUser();
        $removed = $this->createUser();
        $leaving = $this->createUser();
        $collective = $this->createCollective($admin);
        $collective->members()->attach($removed->id, ['role' => 'member']);
        $collective->members()->attach($leaving->id, ['role' => 'member']);

        Passport::actingAs($admin);
        $this->deleteJson("/api/collectives/{$collective->id}/members/{$removed->id}")->assertOk();

        Passport::actingAs($leaving);
        $this->deleteJson("/api/collectives/{$collective->id}/members/{$leaving->id}")->assertOk();

        $this->assertSame('collective_member.removed', $removed->notifications()->sole()->type);
        $this->assertCount(0, $leaving->notifications);
    }

    // --- E-mail conforme as preferências ---

    public function test_email_follows_preferences(): void
    {
        Notification::fake();

        $owner = $this->createUser();
        $visitor = $this->createUser();
        $image = $this->createImage($owner);
        $suggestion = $this->createSuggestion($image, $visitor, ['tombo' => '1']);

        // Padrão: tudo ligado.
        $owner->notify(new ImageCommentCreated($visitor, $image, new Comment(['content' => 'oi'])));
        Notification::assertSentTo($owner, ImageCommentCreated::class,
            fn ($n, array $channels) => $channels === ['database', 'mail']);

        // Comentários desligados: só a central.
        $owner->update(['notification_preferences' => [
            'email_enabled' => true,
            'email' => ['image_comment_created' => false, 'image_suggestion_created' => true],
        ]]);
        Notification::fake();
        $owner->notify(new ImageCommentCreated($visitor, $image, new Comment(['content' => 'oi'])));
        Notification::assertSentTo($owner, ImageCommentCreated::class,
            fn ($n, array $channels) => $channels === ['database']);

        // Aviso sem opção própria: vai por e-mail com o e-mail ligado...
        $visitor->update(['notification_preferences' => [
            'email_enabled' => true,
            'email' => ['image_comment_created' => false, 'image_suggestion_created' => false],
        ]]);
        $visitor->notify(new ImageSuggestionReviewed($owner, $image, $suggestion));
        Notification::assertSentTo($visitor, ImageSuggestionReviewed::class,
            fn ($n, array $channels) => in_array('mail', $channels, true));

        // ...e não vai com o e-mail desligado.
        $visitor->update(['notification_preferences' => ['email_enabled' => false, 'email' => []]]);
        Notification::fake();
        $visitor->notify(new ImageSuggestionReviewed($owner, $image, $suggestion));
        Notification::assertSentTo($visitor, ImageSuggestionReviewed::class,
            fn ($n, array $channels) => $channels === ['database']);
    }

    public function test_email_is_rendered_with_link_to_frontend(): void
    {
        config(['app.frontend_url' => 'https://site.test']);
        $admin = $this->createUser(['name' => 'Ana']);
        $requester = $this->createUser(['name' => 'Rafa']);
        $collective = $this->createCollective($admin);
        $joinRequest = $collective->joinRequests()->create(['user_id' => $requester->id, 'status' => 'pending']);

        $mail = (new CollectiveJoinRequestCreated($requester, $collective, $joinRequest))->toMail($admin);
        $html = (string) $mail->render();

        $this->assertSame('Novo pedido para participar de "Coletivo Teste"', $mail->subject);
        $this->assertStringContainsString('Olá, Ana!', $html);
        $this->assertStringContainsString("https://site.test/coletivos/{$collective->id}", $html);
        $this->assertStringContainsString('https://site.test/eu/editar#notificacoes', $html);
    }

    // --- API da central ---

    public function test_center_lists_and_marks_as_read(): void
    {
        $owner = $this->createUser();
        $visitor = $this->createUser();
        $stranger = $this->createUser();
        $image = $this->createImage($owner);

        Passport::actingAs($visitor);
        $this->postJson('/api/comments', ['image_id' => $image->id, 'content' => 'Um'])->assertStatus(201);
        $this->postJson('/api/comments', ['image_id' => $image->id, 'content' => 'Dois'])->assertStatus(201);

        Passport::actingAs($owner);
        $response = $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 2)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.type', 'image_comment.created');
        $firstId = $response->json('data.0.id');

        // Outra pessoa não consegue marcar a notificação.
        Passport::actingAs($stranger);
        $this->postJson("/api/notifications/{$firstId}/read")->assertNotFound();

        Passport::actingAs($owner);
        $this->postJson("/api/notifications/{$firstId}/read")->assertOk()->assertJsonPath('unread_count', 1);
        $this->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('unread_count', 0);
        $this->getJson('/api/notifications')->assertJsonPath('unread_count', 0);
    }

    public function test_center_requires_login(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->getJson('/api/me/notification-preferences')->assertUnauthorized();
    }

    // --- API das preferências ---

    public function test_preferences_default_and_update(): void
    {
        $user = $this->createUser();
        Passport::actingAs($user);

        $this->getJson('/api/me/notification-preferences')
            ->assertOk()
            ->assertExactJson(['data' => [
                'email_enabled' => true,
                'email' => ['image_comment_created' => true, 'image_suggestion_created' => true],
            ]]);

        $new = [
            'email_enabled' => true,
            'email' => ['image_comment_created' => false, 'image_suggestion_created' => true],
        ];
        $this->putJson('/api/me/notification-preferences', $new)->assertOk()->assertExactJson(['data' => $new]);
        $this->assertSame($new, $user->fresh()->notificationPreferences());

        // Chave desconhecida ou faltando: recusa.
        $this->putJson('/api/me/notification-preferences', [
            'email_enabled' => true,
            'email' => ['image_comment_created' => true, 'image_suggestion_created' => true, 'outra' => true],
        ])->assertStatus(422);
        $this->putJson('/api/me/notification-preferences', [
            'email_enabled' => true,
            'email' => ['image_comment_created' => true],
        ])->assertStatus(422);
    }

    public function test_preferences_are_not_exposed_in_me(): void
    {
        $user = $this->createUser(['notification_preferences' => ['email_enabled' => false]]);
        Passport::actingAs($user);

        $this->getJson('/api/me')->assertOk()->assertJsonMissingPath('user.notification_preferences');
    }
}
