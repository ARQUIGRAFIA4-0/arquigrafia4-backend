<?php

namespace Tests\Feature;

use App\Models\Collective;
use App\Models\CollectiveJoinRequest;
use App\Models\User;
use App\Notifications\CollectiveJoinRequestReviewed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class NotificationCenterTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(?string $name = null): User
    {
        return User::create([
            'name' => $name ?? fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
        ]);
    }

    /** Gera um aviso de verdade para `$user` (pedido aceito no coletivo). */
    private function notify(User $user, string $collectiveName = 'Coletivo Teste'): void
    {
        $admin = $this->createUser('Admin');
        $collective = Collective::create(['name' => $collectiveName]);
        $joinRequest = CollectiveJoinRequest::create([
            'collective_id' => $collective->id,
            'user_id' => $user->id,
            'status' => 'approved',
        ]);

        $user->notify(new CollectiveJoinRequestReviewed($admin, $collective, $joinRequest));
    }

    // --- campanita ---

    public function test_list_shows_only_my_notifications_with_the_unread_count(): void
    {
        [$me, $other] = [$this->createUser(), $this->createUser()];
        $this->notify($me, 'Primeiro');
        $this->notify($me, 'Segundo');
        $this->notify($other);

        Passport::actingAs($me);
        $response = $this->getJson('/api/notifications')->assertOk();

        $response->assertJsonCount(2, 'data')
            ->assertJsonPath('unread_count', 2)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('data.0.type', 'collective_join_request.reviewed')
            ->assertJsonPath('data.0.read_at', null)
            ->assertJsonStructure(['data' => [['id', 'type', 'data' => ['actor', 'collective', 'join_request'], 'read_at', 'created_at']]]);
    }

    public function test_list_is_paginated_by_20_and_the_count_covers_all_pages(): void
    {
        $me = $this->createUser();
        foreach (range(1, 25) as $i) {
            $this->notify($me);
        }

        Passport::actingAs($me);
        $this->getJson('/api/notifications')
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('unread_count', 25)
            ->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/notifications?page=2')->assertJsonCount(5, 'data');
    }

    public function test_mark_one_as_read(): void
    {
        $me = $this->createUser();
        $this->notify($me);
        $this->notify($me);
        $id = $me->notifications()->first()->id;

        Passport::actingAs($me);
        $this->postJson("/api/notifications/{$id}/read")->assertOk()->assertExactJson(['unread_count' => 1]);

        $this->assertNotNull($me->notifications()->find($id)->read_at);
    }

    public function test_cannot_mark_someone_elses_notification(): void
    {
        [$me, $other] = [$this->createUser(), $this->createUser()];
        $this->notify($other);
        $id = $other->notifications()->first()->id;

        Passport::actingAs($me);
        $this->postJson("/api/notifications/{$id}/read")->assertNotFound();

        $this->assertNull($other->notifications()->first()->read_at);
    }

    public function test_mark_all_as_read_only_touches_mine(): void
    {
        [$me, $other] = [$this->createUser(), $this->createUser()];
        $this->notify($me);
        $this->notify($me);
        $this->notify($other);

        Passport::actingAs($me);
        $this->postJson('/api/notifications/read-all')->assertOk()->assertExactJson(['unread_count' => 0]);

        $this->assertSame(0, $me->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_notification_routes_need_a_logged_user(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->postJson('/api/notifications/read-all')->assertUnauthorized();
        $this->postJson('/api/notifications/abc/read')->assertUnauthorized();
        $this->getJson('/api/me/notification-preferences')->assertUnauthorized();
        $this->putJson('/api/me/notification-preferences', [])->assertUnauthorized();
    }

    // --- preferências ---

    public function test_preferences_default_to_everything_on(): void
    {
        Passport::actingAs($this->createUser());

        $this->getJson('/api/me/notification-preferences')
            ->assertOk()
            ->assertExactJson(['data' => [
                'email_enabled' => true,
                'email' => ['image_comment_created' => true, 'image_suggestion_created' => true],
            ]]);
    }

    public function test_preferences_can_be_changed_and_partial_updates_keep_the_rest(): void
    {
        $me = $this->createUser();
        Passport::actingAs($me);

        $this->putJson('/api/me/notification-preferences', ['email' => ['image_suggestion_created' => false]])
            ->assertOk()
            ->assertJsonPath('data.email_enabled', true)
            ->assertJsonPath('data.email.image_suggestion_created', false)
            ->assertJsonPath('data.email.image_comment_created', true);

        $this->putJson('/api/me/notification-preferences', ['email_enabled' => false])
            ->assertOk()
            ->assertJsonPath('data.email_enabled', false)
            ->assertJsonPath('data.email.image_suggestion_created', false);

        $this->assertFalse($me->fresh()->wantsNotificationEmail());
        $this->assertFalse($me->fresh()->wantsNotificationEmail('image_comment_created'));
    }

    public function test_an_option_only_matters_while_email_is_on(): void
    {
        $user = $this->createUser();
        $user->notification_preferences = ['email_enabled' => true, 'email' => ['image_comment_created' => false]];

        $this->assertTrue($user->wantsNotificationEmail());
        $this->assertTrue($user->wantsNotificationEmail('image_suggestion_created'));
        $this->assertFalse($user->wantsNotificationEmail('image_comment_created'));
    }

    public function test_preferences_reject_invalid_values(): void
    {
        Passport::actingAs($this->createUser());

        $this->putJson('/api/me/notification-preferences', ['email_enabled' => 'talvez'])->assertUnprocessable();
        $this->putJson('/api/me/notification-preferences', ['email' => ['inventado' => true]])->assertUnprocessable();
        $this->putJson('/api/me/notification-preferences', ['email' => ['image_comment_created' => 'x']])->assertUnprocessable();
    }

    public function test_preferences_are_private(): void
    {
        $user = $this->createUser();
        $user->notification_preferences = ['email_enabled' => false];
        $user->save();

        Passport::actingAs($user);
        $this->assertArrayNotHasKey('notification_preferences', $this->getJson('/api/me')->json('user'));
        $this->assertArrayNotHasKey('notification_preferences', $user->fresh()->toArray());
    }
}
