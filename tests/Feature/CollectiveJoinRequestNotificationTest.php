<?php

namespace Tests\Feature;

use App\Models\Collective;
use App\Models\CollectiveJoinRequest;
use App\Models\User;
use App\Notifications\CollectiveJoinRequestCreated;
use App\Notifications\CollectiveJoinRequestReviewed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use Tests\TestCase;

class CollectiveJoinRequestNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(array $attributes = []): User
    {
        $user = User::create([
            'name' => $attributes['name'] ?? fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
        ]);

        if (isset($attributes['notification_preferences'])) {
            $user->notification_preferences = $attributes['notification_preferences'];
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

    private function pendingRequest(Collective $collective, User $user): CollectiveJoinRequest
    {
        return CollectiveJoinRequest::create([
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

        Notification::assertSentTo([$first, $second], CollectiveJoinRequestCreated::class);
        Notification::assertNotSentTo([$member, $requester], CollectiveJoinRequestCreated::class);
    }

    public function test_requester_is_told_when_the_request_is_approved(): void
    {
        $this->assertReviewNotifies('approve', 'approved');
    }

    public function test_requester_is_told_when_the_request_is_rejected(): void
    {
        $this->assertReviewNotifies('reject', 'rejected');
    }

    private function assertReviewNotifies(string $action, string $status): void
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
            CollectiveJoinRequestReviewed::class,
            fn (CollectiveJoinRequestReviewed $notification) => $notification->toArray($requester)['join_request']['status'] === $status
        );
        Notification::assertNotSentTo($admin, CollectiveJoinRequestReviewed::class);
    }

    public function test_the_bell_gets_the_notification_in_the_agreed_format(): void
    {
        $admin = $this->createUser();
        $collective = $this->createCollective($admin);
        $requester = $this->createUser(['name' => 'Bruno']);

        Passport::actingAs($requester);
        $this->postJson("/api/collectives/{$collective->id}/join-requests")->assertCreated();

        $notification = $admin->notifications()->sole();
        $this->assertSame('collective_join_request.created', $notification->type);
        $this->assertNull($notification->read_at);
        $this->assertSame($requester->id, $notification->data['actor']['id']);
        $this->assertSame('Bruno', $notification->data['actor']['name']);
        $this->assertArrayHasKey('avatar_url', $notification->data['actor']);
        $this->assertSame(['id' => $collective->id, 'name' => 'Coletivo Teste'], $notification->data['collective']);
        $this->assertSame('pending', $notification->data['join_request']['status']);
    }

    public function test_user_with_email_off_still_gets_the_bell_but_no_email(): void
    {
        $silent = $this->createUser(['notification_preferences' => ['email_enabled' => false]]);
        $listening = $this->createUser();
        $collective = $this->createCollective($silent, $listening);

        Passport::actingAs($this->createUser());
        $this->postJson("/api/collectives/{$collective->id}/join-requests")->assertCreated();

        $this->assertCount(1, $silent->notifications);
        $this->assertCount(1, $listening->notifications);

        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertSame($listening->email, $messages[0]->getOriginalMessage()->getTo()[0]->getAddress());
    }

    public function test_email_goes_through_the_queue_and_the_bell_is_immediate(): void
    {
        $notification = new CollectiveJoinRequestCreated(
            $this->createUser(),
            $this->createCollective(),
            new CollectiveJoinRequest(['status' => 'pending'])
        );

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertSame('sync', $notification->viaConnections()['database']);
        $this->assertArrayNotHasKey('mail', $notification->viaConnections());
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
        $admin = $this->createUser();
        $collective = $this->createCollective($admin);
        $requester = $this->createUser(['name' => '[clique aqui](https://exemplo.invalid)']);

        $mail = (new CollectiveJoinRequestCreated($requester, $collective, new CollectiveJoinRequest(['status' => 'pending'])))
            ->toMail($admin);

        $this->assertStringNotContainsString('href="https://exemplo.invalid"', (string) $mail->render());
    }
}
