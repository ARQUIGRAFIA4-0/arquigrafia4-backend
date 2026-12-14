<?php

namespace Tests\Feature;

use App\Models\Collective;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use App\Models\VRACore\VRACTitle;
use App\Notifications\CollectiveDeleted;
use App\Notifications\CollectiveMemberRemoved;
use App\Notifications\CollectiveMemberRoleChanged;
use App\Notifications\ImageDeleted;
use App\Notifications\ImageRemovedFromCollective;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Tests\TestCase;

class CollectiveEventNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $name = null): User
    {
        return User::create([
            'name' => $name ?? fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
        ]);
    }

    private function createCollective(): Collective
    {
        return Collective::create(['name' => 'Coletivo Teste']);
    }

    private function join(Collective $collective, User $user, string $role = 'member'): void
    {
        $collective->members()->attach($user->id, ['role' => $role]);
    }

    /** Tipos dos avisos de um usuário (sem ordem fixa: podem nascer no mesmo segundo). */
    private function types(User $user): array
    {
        return $user->notifications()->pluck('type')->all();
    }

    private function createImage(User $uploader, ?Collective $collective, string $title = 'Casa Modernista'): VRACImage
    {
        $image = VRACImage::create(['user_id' => $uploader->id, 'collective_id' => $collective?->id]);

        $label = new VRACTitle;
        $label->label = $title;
        $label->pref = true;
        $label->save();
        $image->titles()->sync([$label->id]);

        return $image;
    }

    // --- membro removido ---

    public function test_member_removed_by_an_admin_is_told(): void
    {
        [$admin, $member] = [$this->createUser('Ana'), $this->createUser()];
        $collective = $this->createCollective();
        $this->join($collective, $admin, 'admin');
        $this->join($collective, $member);

        Passport::actingAs($admin);
        $this->deleteJson("/api/collectives/{$collective->id}/members/{$member->id}")->assertOk();

        $notification = $member->notifications()->sole();
        $this->assertSame('collective_member.removed', $notification->type);
        $this->assertSame('Ana', $notification->data['actor']['name']);
        $this->assertSame(['id' => $collective->id, 'name' => 'Coletivo Teste'], $notification->data['collective']);
        $this->assertSame([], $this->types($admin));
    }

    public function test_leaving_on_your_own_is_not_a_removal(): void
    {
        [$admin, $member] = [$this->createUser(), $this->createUser()];
        $collective = $this->createCollective();
        $this->join($collective, $admin, 'admin');
        $this->join($collective, $member);

        Passport::actingAs($member);
        $this->deleteJson("/api/collectives/{$collective->id}/members/{$member->id}")->assertOk();

        $this->assertSame([], $this->types($member));
        $this->assertSame([], $this->types($admin));
    }

    // --- função no coletivo ---

    public function test_promotion_and_demotion_notify_the_member(): void
    {
        [$admin, $member] = [$this->createUser(), $this->createUser()];
        $collective = $this->createCollective();
        $this->join($collective, $admin, 'admin');
        $this->join($collective, $member);

        Passport::actingAs($admin);
        $this->putJson("/api/collectives/{$collective->id}/members/{$member->id}", ['role' => 'admin'])->assertOk();
        $this->putJson("/api/collectives/{$collective->id}/members/{$member->id}", ['role' => 'member'])->assertOk();

        $this->assertEqualsCanonicalizing(['collective_member.promoted', 'collective_member.demoted'], $this->types($member));
        $this->assertSame($admin->id, $member->notifications()->first()->data['actor']['id']);
    }

    public function test_an_unchanged_role_is_not_notified(): void
    {
        [$admin, $member] = [$this->createUser(), $this->createUser()];
        $collective = $this->createCollective();
        $this->join($collective, $admin, 'admin');
        $this->join($collective, $member);

        Passport::actingAs($admin);
        $this->putJson("/api/collectives/{$collective->id}/members/{$member->id}", ['role' => 'member'])->assertOk();

        $this->assertSame([], $this->types($member));
    }

    public function test_an_admin_demoting_themselves_is_not_notified(): void
    {
        [$first, $second] = [$this->createUser(), $this->createUser()];
        $collective = $this->createCollective();
        $this->join($collective, $first, 'admin');
        $this->join($collective, $second, 'admin');

        Passport::actingAs($first);
        $this->putJson("/api/collectives/{$collective->id}/members/{$first->id}", ['role' => 'member'])->assertOk();

        $this->assertSame([], $this->types($first));
        $this->assertSame([], $this->types($second));
    }

    // --- imagem excluída ---

    public function test_uploader_is_told_when_another_member_deletes_the_image(): void
    {
        Storage::fake('public');
        [$uploader, $other] = [$this->createUser(), $this->createUser('Bruno')];
        $collective = $this->createCollective();
        $this->join($collective, $uploader);
        $this->join($collective, $other);
        $image = $this->createImage($uploader, $collective);

        Passport::actingAs($other);
        $this->deleteJson("/api/images/{$image->id}")->assertOk();

        $notification = $uploader->notifications()->sole();
        $this->assertSame('image.deleted', $notification->type);
        $this->assertSame('Bruno', $notification->data['actor']['name']);
        $this->assertSame(['id' => $image->id, 'title' => 'Casa Modernista'], $notification->data['image']);
        $this->assertSame($collective->id, $notification->data['collective']['id']);
        $this->assertSame([], $this->types($other));
    }

    public function test_deleting_your_own_image_does_not_notify(): void
    {
        Storage::fake('public');
        $uploader = $this->createUser();
        $collective = $this->createCollective();
        $this->join($collective, $uploader);
        $image = $this->createImage($uploader, $collective);

        Passport::actingAs($uploader);
        $this->deleteJson("/api/images/{$image->id}")->assertOk();

        $this->assertSame([], $this->types($uploader));
    }

    // --- imagem tirada do coletivo ---

    public function test_uploader_is_told_when_another_member_takes_the_image_out_of_the_collective(): void
    {
        [$uploader, $other] = [$this->createUser(), $this->createUser('Bruno')];
        $collective = $this->createCollective();
        $this->join($collective, $uploader);
        $this->join($collective, $other);
        $image = $this->createImage($uploader, $collective);

        Passport::actingAs($other);
        $this->putJson("/api/images/{$image->id}", ['collective_id' => null])->assertOk();

        $this->assertNull($image->fresh()->collective_id);
        $this->assertSame($uploader->id, $image->fresh()->user_id);

        $notification = $uploader->notifications()->sole();
        $this->assertSame('image.removed_from_collective', $notification->type);
        $this->assertSame('Bruno', $notification->data['actor']['name']);
        $this->assertSame('Casa Modernista', $notification->data['image']['title']);
        $this->assertSame($collective->id, $notification->data['collective']['id']);
    }

    public function test_other_image_edits_and_own_removals_do_not_notify(): void
    {
        [$uploader, $other] = [$this->createUser(), $this->createUser()];
        $collective = $this->createCollective();
        $this->join($collective, $uploader);
        $this->join($collective, $other);
        $image = $this->createImage($uploader, $collective);

        Passport::actingAs($other);
        $this->putJson("/api/images/{$image->id}", ['title' => 'Novo título'])->assertOk();
        $this->putJson("/api/images/{$image->id}", ['collective_id' => $collective->id])->assertOk();
        $this->assertSame([], $this->types($uploader));

        Passport::actingAs($uploader);
        $this->putJson("/api/images/{$image->id}", ['collective_id' => null])->assertOk();
        $this->assertSame([], $this->types($uploader));
    }

    // --- coletivo excluído ---

    public function test_every_member_but_the_one_who_deleted_is_told(): void
    {
        [$admin, $otherAdmin, $member] = [$this->createUser('Ana'), $this->createUser(), $this->createUser()];
        $collective = $this->createCollective();
        $this->join($collective, $admin, 'admin');
        $this->join($collective, $otherAdmin, 'admin');
        $this->join($collective, $member);

        Passport::actingAs($admin);
        $this->deleteJson("/api/collectives/{$collective->id}")->assertOk();

        foreach ([$otherAdmin, $member] as $user) {
            $notification = $user->notifications()->sole();
            $this->assertSame('collective.deleted', $notification->type);
            $this->assertSame('Ana', $notification->data['actor']['name']);
            $this->assertSame(['id' => $collective->id, 'name' => 'Coletivo Teste'], $notification->data['collective']);
        }
        $this->assertSame([], $this->types($admin));
    }

    // --- preferências e e-mail ---

    public function test_email_off_keeps_the_bell_and_skips_the_email(): void
    {
        [$admin, $member] = [$this->createUser(), $this->createUser()];
        $member->notification_preferences = ['email_enabled' => false];
        $member->save();
        $collective = $this->createCollective();
        $this->join($collective, $admin, 'admin');
        $this->join($collective, $member);

        Passport::actingAs($admin);
        $this->deleteJson("/api/collectives/{$collective->id}/members/{$member->id}")->assertOk();

        $this->assertSame(['collective_member.removed'], $this->types($member));
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
    }

    public function test_the_emails_are_built_and_have_no_gendered_wording(): void
    {
        $actor = $this->createUser('Bruno');
        $user = $this->createUser('Ana');
        $collective = $this->createCollective();
        $image = $this->createImage($user, $collective);

        $mails = [
            new CollectiveMemberRemoved($actor, $collective),
            new CollectiveMemberRoleChanged($actor, $collective, true),
            new CollectiveMemberRoleChanged($actor, $collective, false),
            new ImageDeleted($actor, $image, $collective),
            new ImageDeleted($actor, $image, null),
            new ImageRemovedFromCollective($actor, $image, $collective),
            new CollectiveDeleted($actor, $collective),
        ];

        foreach ($mails as $notification) {
            $mail = $notification->toMail($user);
            $html = (string) $mail->render();

            $this->assertStringContainsString('Olá, Ana!', $html);
            $this->assertStringContainsString('Bruno', $html);
            $this->assertStringNotContainsString('(a)', $html.$mail->subject);
        }
    }
}
