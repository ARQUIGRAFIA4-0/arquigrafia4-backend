<?php

namespace Tests\Feature;

use App\Models\Collective;
use App\Models\CollectiveJoinRequest;
use App\Models\User;
use App\Notifications\JoinRequestReceived;
use App\Notifications\JoinRequestReviewed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use Tests\TestCase;

class JoinRequestNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(array $attributes = []): User
    {
        $user = User::create([
            'name' => $attributes['name'] ?? fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
        ]);

        if (isset($attributes['email_notifications'])) {
            $user->email_notifications = $attributes['email_notifications'];
            $user->save();
        }

        return $user;
    }

    private function createCollective(User ...$admins): Collective
    {
        $collective = Collective::create(['name' => 'Coletivo Teste']);

        foreach ($admins as $admin) {
            $collective->members()->attach($admin->id, ['role' => 'admin']);
        }

        return $collective;
    }

    private function pendingRequest(Collective $collective, User $user): void
    {
        CollectiveJoinRequest::create([
            'collective_id' => $collective->id,
            'user_id' => $user->id,
            'status' => 'pending',
        ]);
    }

    public function test_all_admins_are_told_about_a_new_request(): void
    {
        Notification::fake();
        [$first, $second, $member, $requester] = [$this->createUser(), $this->createUser(), $this->createUser(), $this->createUser()];
        $collective = $this->createCollective($first, $second);
        $collective->members()->attach($member->id, ['role' => 'member']);

        Passport::actingAs($requester);
        $this->postJson("/api/collectives/{$collective->id}/join-requests")->assertCreated();

        Notification::assertSentTo([$first, $second], JoinRequestReceived::class);
        Notification::assertNotSentTo([$member, $requester], JoinRequestReceived::class);
    }

    public function test_requester_is_told_when_the_request_is_approved(): void
    {
        $this->assertReviewNotifies('approve', true);
    }

    public function test_requester_is_told_when_the_request_is_rejected(): void
    {
        $this->assertReviewNotifies('reject', false);
    }

    private function assertReviewNotifies(string $action, bool $approved): void
    {
        Notification::fake();
        [$admin, $requester] = [$this->createUser(), $this->createUser()];
        $collective = $this->createCollective($admin);
        $this->pendingRequest($collective, $requester);

        Passport::actingAs($admin);
        $this->putJson("/api/collectives/{$collective->id}/join-requests/{$requester->id}", ['action' => $action])
            ->assertOk();

        Notification::assertSentTo(
            $requester,
            JoinRequestReviewed::class,
            fn (JoinRequestReviewed $notification) => $notification->approved === $approved
        );
        Notification::assertNotSentTo($admin, JoinRequestReviewed::class);
    }

    public function test_user_who_turned_notifications_off_receives_nothing(): void
    {
        Notification::fake();
        $silent = $this->createUser(['email_notifications' => false]);
        $listening = $this->createUser();
        $collective = $this->createCollective($silent, $listening);

        Passport::actingAs($this->createUser());
        $this->postJson("/api/collectives/{$collective->id}/join-requests")->assertCreated();

        Notification::assertSentTo($listening, JoinRequestReceived::class);
        Notification::assertNotSentTo($silent, JoinRequestReceived::class);
    }

    public function test_notifications_go_through_the_queue(): void
    {
        $this->assertInstanceOf(ShouldQueue::class, new JoinRequestReceived('id', 'Coletivo', 'Pessoa'));
        $this->assertInstanceOf(ShouldQueue::class, new JoinRequestReviewed('id', 'Coletivo', true));
    }

    public function test_email_is_really_built_and_sent(): void
    {
        $admin = $this->createUser(['name' => 'Ana']);
        $collective = $this->createCollective($admin);

        Passport::actingAs($this->createUser(['name' => 'Bruno']));
        $this->postJson("/api/collectives/{$collective->id}/join-requests")->assertCreated();

        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);

        $email = $messages[0]->getOriginalMessage();
        $this->assertSame($admin->email, $email->getTo()[0]->getAddress());
        $this->assertSame('Novo pedido para entrar no coletivo Coletivo Teste', $email->getSubject());
        $this->assertStringContainsString('Bruno quer entrar no coletivo Coletivo Teste.', $email->getHtmlBody());
        $this->assertStringContainsString(config('app.frontend_url')."/coletivos/{$collective->id}", $email->getHtmlBody());
    }

    public function test_a_user_name_cannot_become_a_link_in_the_email(): void
    {
        $mail = (new JoinRequestReceived('id', 'Coletivo', '[clique aqui](https://exemplo.invalid)'))
            ->toMail($this->createUser());

        $this->assertStringNotContainsString('href="https://exemplo.invalid"', (string) $mail->render());
    }

    public function test_user_can_turn_notifications_off_and_on(): void
    {
        $user = $this->createUser();
        Passport::actingAs($user);

        $this->getJson('/api/me')->assertOk()->assertJsonPath('user.email_notifications', true);

        $this->patchJson('/api/me/notifications', ['email_notifications' => false])
            ->assertOk()
            ->assertJsonPath('email_notifications', false);
        $this->assertFalse($user->fresh()->email_notifications);

        $this->patchJson('/api/me/notifications', ['email_notifications' => true])->assertOk();
        $this->assertTrue($user->fresh()->email_notifications);
    }

    public function test_preference_needs_a_value_and_a_logged_user(): void
    {
        $this->patchJson('/api/me/notifications', ['email_notifications' => false])->assertUnauthorized();

        Passport::actingAs($this->createUser());
        $this->patchJson('/api/me/notifications', [])->assertUnprocessable();
    }

    public function test_preference_is_not_public(): void
    {
        $this->assertArrayNotHasKey('email_notifications', $this->createUser()->toArray());
    }
}
