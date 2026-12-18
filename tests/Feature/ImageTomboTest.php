<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use App\Models\VRACore\VRACImage;
use App\Models\VRACore\VRACTitle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ImageTomboTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(): User
    {
        return User::create([
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
        ]);
    }

    public function test_image_detail_exposes_the_tombo(): void
    {
        $image = VRACImage::create([
            'user_id' => $this->createUser()->id,
            'tombo' => '9A8148',
        ]);

        $response = $this->getJson("/api/images/{$image->id}");

        $response->assertStatus(200)->assertJsonPath('data.tombo', '9A8148');
    }

    public function test_owner_can_update_the_tombo(): void
    {
        $owner = $this->createUser();
        $image = VRACImage::create(['user_id' => $owner->id]);

        Passport::actingAs($owner);

        $response = $this->putJson("/api/images/{$image->id}", ['tombo' => 'FAU-123']);

        $response->assertStatus(200)->assertJsonPath('data.tombo', 'FAU-123');
        $this->assertDatabaseHas('vrac_images', ['id' => $image->id, 'tombo' => 'FAU-123']);
    }

    public function test_update_without_tombo_keeps_the_current_value(): void
    {
        $owner = $this->createUser();
        $image = VRACImage::create(['user_id' => $owner->id, 'tombo' => 'FICA']);

        Passport::actingAs($owner);

        $response = $this->putJson("/api/images/{$image->id}", ['title' => 'Novo título']);

        $response->assertStatus(200)->assertJsonPath('data.tombo', 'FICA');
        $this->assertDatabaseHas('vrac_images', ['id' => $image->id, 'tombo' => 'FICA']);
    }

    public function test_non_owner_cannot_update_the_tombo(): void
    {
        $image = VRACImage::create([
            'user_id' => $this->createUser()->id,
            'tombo' => 'ORIGINAL',
        ]);

        Passport::actingAs($this->createUser());

        $response = $this->putJson("/api/images/{$image->id}", ['tombo' => 'OUTRO']);

        $response->assertStatus(403);
        $this->assertDatabaseHas('vrac_images', ['id' => $image->id, 'tombo' => 'ORIGINAL']);
    }

    public function test_tombo_longer_than_64_characters_is_rejected(): void
    {
        $owner = $this->createUser();
        $image = VRACImage::create(['user_id' => $owner->id]);

        Passport::actingAs($owner);

        $response = $this->putJson("/api/images/{$image->id}", ['tombo' => str_repeat('a', 65)]);

        $response->assertStatus(422)->assertJsonValidationErrors(['tombo']);
    }

    // --- busca por tombo ---

    private function imageWithTombo(?string $tombo): VRACImage
    {
        return VRACImage::create(['user_id' => $this->createUser()->id, 'tombo' => $tombo]);
    }

    private function searchTombo(string $tombo, array $extra = [])
    {
        return $this->getJson('/api/images?'.http_build_query(['tombo' => $tombo] + $extra));
    }

    private function foundIds($response): array
    {
        return collect($response->json('data'))->pluck('id')->sort()->values()->all();
    }

    public function test_search_finds_images_whose_tombo_starts_with_the_text(): void
    {
        $full = $this->imageWithTombo('FAr78/728.3ob');
        $other = $this->imageWithTombo('FAr79/100');
        $this->imageWithTombo(null);

        $response = $this->searchTombo('FAr78')->assertOk();

        $this->assertSame([$full->id], $this->foundIds($response));
        $this->assertNotContains($other->id, $this->foundIds($response));
    }

    public function test_search_by_the_whole_tombo_finds_every_image_that_shares_it(): void
    {
        $first = $this->imageWithTombo('3830');
        $second = $this->imageWithTombo('3830');
        $this->imageWithTombo('3831');

        $response = $this->searchTombo('3830')->assertOk();

        $this->assertSame(collect([$first->id, $second->id])->sort()->values()->all(), $this->foundIds($response));
    }

    public function test_search_ignores_letter_case(): void
    {
        $image = $this->imageWithTombo('FAr78/728.3ob');

        $this->assertSame([$image->id], $this->foundIds($this->searchTombo('far78')->assertOk()));
        $this->assertSame([$image->id], $this->foundIds($this->searchTombo('FAR78/728.3OB')->assertOk()));
    }

    public function test_search_does_not_match_the_text_in_the_middle_of_a_tombo(): void
    {
        $this->imageWithTombo('83830');

        $this->assertSame([], $this->foundIds($this->searchTombo('38')->assertOk()));
    }

    public function test_search_treats_percent_and_underscore_as_plain_text(): void
    {
        $this->imageWithTombo('ABC123');
        $literal = $this->imageWithTombo('A_C%1');

        $this->assertSame([], $this->foundIds($this->searchTombo('A%')->assertOk()));
        $this->assertSame([$literal->id], $this->foundIds($this->searchTombo('A_C%')->assertOk()));
    }

    public function test_search_with_a_leading_zero_is_not_ignored(): void
    {
        $this->imageWithTombo('0123');
        $this->imageWithTombo('9999');

        $this->assertCount(1, $this->searchTombo('0')->assertOk()->json('data'));
    }

    public function test_search_combines_with_other_filters(): void
    {
        $match = $this->imageWithTombo('FAr78/1');
        $match->titles()->sync([$this->title('Casa Modernista')->id]);
        $otherTitle = $this->imageWithTombo('FAr78/2');
        $otherTitle->titles()->sync([$this->title('Edifício Copan')->id]);

        $response = $this->searchTombo('FAr78', ['title' => 'Casa'])->assertOk();

        $this->assertSame([$match->id], $this->foundIds($response));
    }

    public function test_the_exact_tombo_comes_first_and_the_rest_follow_in_tombo_order(): void
    {
        $longer = $this->imageWithTombo('4543');
        $exact = $this->imageWithTombo('454');
        $other = $this->imageWithTombo('4541');
        $this->imageWithTombo('999');

        $ids = collect($this->searchTombo('454')->assertOk()->json('data'))->pluck('id')->all();

        $this->assertSame([$exact->id, $other->id, $longer->id], $ids);
    }

    public function test_the_tombo_order_is_stable_across_pages(): void
    {
        foreach (range(1, 25) as $n) {
            $this->imageWithTombo(sprintf('T%02d', $n));
        }

        $first = collect($this->searchTombo('T', ['per_page' => 10, 'page' => 1])->assertOk()->json('data'))->pluck('id');
        $second = collect($this->searchTombo('T', ['per_page' => 10, 'page' => 2])->assertOk()->json('data'))->pluck('id');
        $third = collect($this->searchTombo('T', ['per_page' => 10, 'page' => 3])->assertOk()->json('data'))->pluck('id');

        $all = $first->merge($second)->merge($third);
        $this->assertCount(25, $all);
        $this->assertCount(25, $all->unique());
    }

    public function test_sort_by_still_wins_over_the_tombo_order(): void
    {
        $older = $this->imageWithTombo('FAr78/9');
        $older->forceFill(['created_at' => now()->subDay()])->save();
        $newer = $this->imageWithTombo('FAr78/1');

        $ids = collect($this->searchTombo('FAr78', ['sort_by' => 'created_at', 'sort_order' => 'asc'])->assertOk()->json('data'))->pluck('id')->all();

        $this->assertSame([$older->id, $newer->id], $ids);
    }

    public function test_without_a_tombo_the_default_order_is_still_random(): void
    {
        foreach (range(1, 30) as $n) {
            $this->imageWithTombo(sprintf('R%02d', $n));
        }

        $orders = collect(range(1, 4))->map(
            fn () => collect($this->getJson('/api/images?per_page=30')->assertOk()->json('data'))->pluck('id')->implode(',')
        );

        $this->assertGreaterThan(1, $orders->unique()->count());
    }

    public function test_tombo_longer_than_64_characters_is_rejected_in_the_search(): void
    {
        $this->searchTombo(str_repeat('a', 65))->assertStatus(422)->assertJsonValidationErrors(['tombo']);
    }

    public function test_map_search_also_filters_by_tombo(): void
    {
        Cache::flush(); // o mapa guarda o resultado por filtro

        $location = Location::create(['latitude' => -23.55, 'longitude' => -46.63, 'label' => 'São Paulo']);

        $match = $this->imageWithTombo('FAr78/1');
        $match->locations()->sync([$location->id]);
        $other = $this->imageWithTombo('XYZ/2');
        $other->locations()->sync([$location->id]);

        $response = $this->getJson('/api/locations/geojson/search?tombo=FAr78')->assertOk();

        $this->assertCount(1, $response->json('features'));
    }

    private function title(string $label): VRACTitle
    {
        $title = new VRACTitle;
        $title->label = $label;
        $title->pref = true;
        $title->save();

        return $title;
    }

    public function test_null_clears_the_tombo(): void
    {
        $owner = $this->createUser();
        $image = VRACImage::create(['user_id' => $owner->id, 'tombo' => 'APAGAR']);

        Passport::actingAs($owner);

        $response = $this->putJson("/api/images/{$image->id}", ['tombo' => null]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('vrac_images', ['id' => $image->id, 'tombo' => null]);
    }
}
