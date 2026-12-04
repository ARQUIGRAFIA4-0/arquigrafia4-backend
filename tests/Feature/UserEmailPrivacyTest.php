<?php

namespace Tests\Feature;

use App\Models\ImageSuggestion;
use App\Models\Report;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use App\Models\VRACore\VRACWork;
use App\Models\WorkSuggestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Tests\TestCase;

class UserEmailPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $name): User
    {
        return User::create([
            'name' => $name,
            'email' => fake()->unique()->userName().'@privado.test',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);
    }

    /** No e-mail address of these users may appear anywhere in the response body. */
    private function assertNoEmailOf(TestResponse $response, User ...$users): void
    {
        $response->assertSuccessful();

        foreach ($users as $user) {
            $this->assertStringNotContainsString($user->email, $response->getContent());
        }

        $this->assertStringNotContainsString('email_verified_at', $response->getContent());
    }

    private function reviewedSuggestionData(User $author, User $reviewer): array
    {
        return [
            'id' => (string) Str::uuid(),
            'user_id' => $author->id,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'status' => 'accepted',
            'payload' => ['title' => 'Novo'],
        ];
    }

    public function test_public_image_detail_hides_the_uploader_email(): void
    {
        $owner = $this->createUser('Dona da imagem');
        $image = VRACImage::create(['user_id' => $owner->id]);

        $response = $this->getJson("/api/images/{$image->id}");

        $this->assertNoEmailOf($response, $owner);
        $response->assertJsonPath('data.user.name', 'Dona da imagem')
            ->assertJsonPath('data.user.id', $owner->id);
    }

    public function test_image_update_response_hides_the_uploader_email(): void
    {
        $owner = $this->createUser('Dona da imagem');
        $image = VRACImage::create(['user_id' => $owner->id]);
        Passport::actingAs($owner->fresh());

        $response = $this->putJson("/api/images/{$image->id}", ['title' => 'Editado']);

        $this->assertNoEmailOf($response, $owner);
    }

    public function test_public_image_suggestions_hide_author_and_reviewer_emails(): void
    {
        $author = $this->createUser('Quem sugeriu');
        $reviewer = $this->createUser('Quem revisou');
        $image = VRACImage::create(['user_id' => $reviewer->id]);
        $suggestion = ImageSuggestion::create(
            $this->reviewedSuggestionData($author, $reviewer) + ['image_id' => $image->id]
        );

        foreach (["/api/image-suggestions?image_id={$image->id}", "/api/image-suggestions/{$suggestion->id}"] as $url) {
            $response = $this->getJson($url);

            $this->assertNoEmailOf($response, $author, $reviewer);
            $this->assertStringContainsString('Quem sugeriu', $response->getContent());
            $this->assertStringContainsString('Quem revisou', $response->getContent());
        }
    }

    public function test_public_work_suggestions_hide_author_and_reviewer_emails(): void
    {
        $author = $this->createUser('Quem sugeriu');
        $reviewer = $this->createUser('Quem revisou');
        $suggestion = WorkSuggestion::create(
            $this->reviewedSuggestionData($author, $reviewer) + ['work_id' => VRACWork::create()->id]
        );

        foreach (['/api/work-suggestions', "/api/work-suggestions/{$suggestion->id}"] as $url) {
            $response = $this->getJson($url);

            $this->assertNoEmailOf($response, $author, $reviewer);
            $this->assertStringContainsString('Quem sugeriu', $response->getContent());
        }
    }

    public function test_reports_hide_the_reporter_email(): void
    {
        $reporter = $this->createUser('Quem denunciou');
        $reader = $this->createUser('Quem consulta');
        $image = VRACImage::create(['user_id' => $reader->id]);
        $report = Report::create([
            'reportable_type' => VRACImage::class,
            'reportable_id' => $image->id,
            'reporter_id' => $reporter->id,
            'reason' => 'copyright',
            'status' => 'pending',
        ]);
        Passport::actingAs($reader->fresh());

        foreach (['/api/reports', "/api/reports/{$report->id}"] as $url) {
            $this->assertNoEmailOf($this->getJson($url), $reporter);
        }
    }

    public function test_me_still_returns_the_own_email(): void
    {
        $user = $this->createUser('Eu mesma');
        Passport::actingAs($user->fresh());

        $response = $this->getJson('/api/me');

        $response->assertStatus(200)->assertJsonPath('user.email', $user->email);
        $this->assertNotNull($response->json('user.email_verified_at'));
    }

    public function test_hiding_the_email_does_not_change_how_the_model_reads_it(): void
    {
        $user = $this->createUser('Interna');

        $fresh = User::where('email', $user->email)->firstOrFail();

        // Login, notifications and password recovery read the attribute directly.
        $this->assertSame($user->email, $fresh->email);
        $this->assertSame($user->email, $fresh->routeNotificationFor('mail'));
    }
}
