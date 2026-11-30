<?php

namespace Tests\Feature;

use App\Models\Collective;
use App\Models\User;
use App\Models\VRACore\VRACAgentRole;
use App\Models\VRACore\VRACContributorName;
use App\Models\VRACore\VRACImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Jcupitt\Vips\Image as VipsImage;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ImageUploadTest extends TestCase
{
    use RefreshDatabase;

    private string $tempStorage;

    protected function setUp(): void
    {
        parent::setUp();

        // The app writes originals, derivatives and tiles through storage_path(),
        // so Storage::fake() is not enough: move the whole storage directory.
        // The Passport keys stay where they are.
        Passport::loadKeysFrom(storage_path());

        $this->tempStorage = sys_get_temp_dir().'/image-upload-test-'.Str::random(12);
        File::makeDirectory($this->tempStorage.'/app/public', 0775, true);
        $this->app->useStoragePath($this->tempStorage);
        config(['filesystems.disks.public.root' => $this->tempStorage.'/app/public']);
        Storage::forgetDisk('public');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempStorage);

        parent::tearDown();
    }

    private function createUser(): User
    {
        return User::create([
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
        ]);
    }

    private function picture(int $width = 600, int $height = 400): VipsImage
    {
        return VipsImage::black($width, $height, ['bands' => 3])->add(120)->cast('uchar')->copy(['interpretation' => 'srgb']);
    }

    private function file(string $name, string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    // Other test classes use DatabaseTruncation and leave rows behind, so count from here.
    private int $imagesBefore = 0;

    private function upload(UploadedFile $file)
    {
        $this->imagesBefore = VRACImage::withTrashed()->count();
        $user = $this->createUser();
        VRACAgentRole::firstOrCreate(['label' => 'fotógrafo']);
        $photographer = VRACContributorName::create(['name' => 'Fulano de Tal', 'type' => 'personal']);

        Passport::actingAs($user);

        return $this->postJson('/api/images', [
            'image' => $file,
            'user_id' => $user->id,
            'photographer' => $photographer->id,
            'license' => 'by',
            'title' => 'Fachada',
        ]);
    }

    private function assertStoredAsJpeg(TestResponse $response, int $width, int $height): VipsImage
    {
        $response->assertSuccessful();
        $this->assertSame($this->imagesBefore + 1, VRACImage::withTrashed()->count());
        $image = VRACImage::findOrFail($response->json('data.id'));
        $path = $image->path('original', 'absolute');

        $this->assertFileExists($path);
        $this->assertSame('image/jpeg', mime_content_type($path));

        $stored = VipsImage::newFromFile($path);
        $this->assertSame([$width, $height], [$stored->width, $stored->height]);
        $this->assertSame($width, $image->sizes['original']['width']);
        $this->assertSame($height, $image->sizes['original']['height']);
        $this->assertFileExists($image->path('thumb', 'absolute'));

        return $stored;
    }

    public function test_jpg_upload_works(): void
    {
        $response = $this->upload($this->file('foto.jpg', $this->picture()->writeToBuffer('.jpg')));

        $this->assertStoredAsJpeg($response, 600, 400);
    }

    public function test_png_upload_works(): void
    {
        $response = $this->upload($this->file('foto.png', $this->picture()->writeToBuffer('.png')));

        $this->assertStoredAsJpeg($response, 600, 400);
    }

    public function test_transparent_png_gets_a_white_background(): void
    {
        $transparent = VipsImage::black(600, 400, ['bands' => 4])->cast('uchar')->copy(['interpretation' => 'srgb']);

        $response = $this->upload($this->file('logo.png', $transparent->writeToBuffer('.png')));

        foreach ($this->assertStoredAsJpeg($response, 600, 400)->getpoint(50, 50) as $channel) {
            $this->assertGreaterThan(250, $channel);
        }
    }

    public function test_jpg_with_exif_orientation_is_stored_upright(): void
    {
        $sideways = $this->picture()->copy();
        $sideways->set('orientation', 6); // 90 degrees: 600x400 must become 400x600

        $response = $this->upload($this->file('celular.jpg', $sideways->writeToBuffer('.jpg')));

        $this->assertStoredAsJpeg($response, 400, 600);
        $this->assertSame(200, VRACImage::findOrFail($response->json('data.id'))->sizes['thumb']['width']);
    }

    public function test_unreadable_file_is_rejected_and_leaves_no_record(): void
    {
        $this->upload($this->file('roto.png', "\x89PNG\r\n\x1a\n".str_repeat('x', 200)))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image']);

        $this->assertSame($this->imagesBefore, VRACImage::withTrashed()->count());
    }

    public function test_user_avatar_accepts_png(): void
    {
        $user = $this->createUser();
        Passport::actingAs($user);

        $this->postJson("/api/users/{$user->id}", [
            '_method' => 'PUT',
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $this->file('avatar.png', $this->picture()->writeToBuffer('.png')),
        ])->assertSuccessful();

        Storage::disk('public')->assertExists("avatars/users/{$user->id}.webp");
    }

    public function test_collective_avatar_accepts_png_on_create_and_update(): void
    {
        Passport::actingAs($this->createUser());

        $this->postJson('/api/collectives', [
            'name' => 'Coletivo PNG',
            'avatar' => $this->file('avatar.png', $this->picture()->writeToBuffer('.png')),
        ])->assertSuccessful();

        $collective = Collective::where('name', 'Coletivo PNG')->firstOrFail();
        Storage::disk('public')->assertExists("avatars/collectives/{$collective->id}.webp");

        $this->postJson("/api/collectives/{$collective->id}", [
            '_method' => 'PUT',
            'avatar' => $this->file('novo.png', $this->picture(300, 500)->writeToBuffer('.png')),
        ])->assertSuccessful();

        Storage::disk('public')->assertExists("avatars/collectives/{$collective->id}.webp");
    }

    private function corruptPng(): UploadedFile
    {
        return $this->file('roto.png', "\x89PNG\r\n\x1a\n".str_repeat('x', 200));
    }

    private function giveAvatar(User|Collective $owner, string $path): void
    {
        Storage::disk('public')->put($path, 'avatar anterior');
        $owner->forceFill(['avatar_path' => $path])->save();
    }

    private function collectiveAdministeredBy(User $admin): Collective
    {
        $collective = new Collective;
        $collective->name = 'Coletivo';
        $collective->save();
        $collective->members()->attach($admin->id, ['role' => 'admin']);

        return $collective;
    }

    public function test_failed_user_avatar_change_keeps_the_previous_one(): void
    {
        $user = $this->createUser();
        $path = "avatars/users/{$user->id}.webp";
        $this->giveAvatar($user, $path);
        Passport::actingAs($user);

        $response = $this->postJson("/api/users/{$user->id}", [
            '_method' => 'PUT',
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $this->corruptPng(),
        ]);

        Storage::disk('public')->assertExists($path);
        $this->assertSame('avatar anterior', Storage::disk('public')->get($path));
        $this->assertSame($path, $user->fresh()->avatar_path);

        $response->assertStatus(422)->assertJsonValidationErrors(['avatar']);
    }

    public function test_failed_collective_avatar_change_keeps_the_previous_one(): void
    {
        $admin = $this->createUser();
        $collective = $this->collectiveAdministeredBy($admin);
        $path = "avatars/collectives/{$collective->id}.webp";
        $this->giveAvatar($collective, $path);
        Passport::actingAs($admin);

        $response = $this->postJson("/api/collectives/{$collective->id}", [
            '_method' => 'PUT',
            'avatar' => $this->corruptPng(),
        ]);

        Storage::disk('public')->assertExists($path);
        $this->assertSame('avatar anterior', Storage::disk('public')->get($path));
        $this->assertSame($path, $collective->fresh()->avatar_path);

        $response->assertStatus(422)->assertJsonValidationErrors(['avatar']);
    }

    public function test_unreadable_avatar_does_not_leave_a_collective_without_admin(): void
    {
        Passport::actingAs($this->createUser());
        $before = Collective::count();

        $response = $this->postJson('/api/collectives', [
            'name' => 'Coletivo quebrado',
            'avatar' => $this->corruptPng(),
        ]);

        $this->assertSame($before, Collective::count());

        $response->assertStatus(422)->assertJsonValidationErrors(['avatar']);
    }

    public function test_successful_avatar_change_replaces_the_previous_file_and_leaves_no_leftovers(): void
    {
        $user = $this->createUser();
        $this->giveAvatar($user, 'avatars/users/antigo.jpg');
        Passport::actingAs($user);

        $this->postJson("/api/users/{$user->id}", [
            '_method' => 'PUT',
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $this->file('novo.png', $this->picture()->writeToBuffer('.png')),
        ])->assertSuccessful();

        $path = "avatars/users/{$user->id}.webp";
        $this->assertSame($path, $user->fresh()->avatar_path);
        $this->assertSame([$path], Storage::disk('public')->files('avatars/users'));

        $stored = VipsImage::newFromBuffer(Storage::disk('public')->get($path));
        $this->assertSame([400, 400], [$stored->width, $stored->height]);
    }

    private function imageWithTiles(?array $sizes): VRACImage
    {
        $image = VRACImage::create(['user_id' => $this->createUser()->id, 'sizes' => $sizes]);
        Storage::disk('public')->put($image->path('info'), json_encode(['width' => 600, 'height' => 400]));

        return $image;
    }

    public function test_manifest_of_an_image_without_sizes_has_no_thumbnail(): void
    {
        $image = $this->imageWithTiles(null);

        $this->getJson("/iiif/{$image->id}/manifest")
            ->assertStatus(200)
            ->assertJsonMissingPath('thumbnail');
    }

    public function test_manifest_keeps_the_thumbnail_when_the_image_has_sizes(): void
    {
        $image = $this->imageWithTiles([
            'thumb' => ['width' => 300, 'height' => 200],
            'mid' => ['width' => 600, 'height' => 400],
        ]);

        $response = $this->getJson("/iiif/{$image->id}/manifest")->assertStatus(200);

        $this->assertStringContainsString('full/300,200/0/default.jpg', $response->json('thumbnail.0.id'));
    }
}
