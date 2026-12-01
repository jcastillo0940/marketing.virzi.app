<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NewsletterMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketing_can_upload_safe_raster_asset_and_public_url_serves_it(): void
    {
        Storage::fake('local');
        $actor = User::factory()->create(['role' => 'marketing']);
        $response = $this->actingAs($actor)->postJson('/newsletter-media', [
            'image' => $this->validPng('banner.png'),
        ])->assertCreated()->assertJsonStructure(['id', 'url']);

        $asset = DB::table('newsletter_media')->first();
        $this->assertSame($actor->id, $asset->uploaded_by);
        $this->assertSame('image/png', $asset->mime_type);
        $this->assertStringNotContainsString('banner.png', $asset->storage_path);
        Storage::disk('local')->assertExists($asset->storage_path);
        $this->get($response->json('url'))->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_unauthorized_users_and_active_svg_uploads_are_rejected(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'branch']))
            ->postJson('/newsletter-media', ['image' => $this->validPng('x.png')])
            ->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->postJson('/newsletter-media', ['image' => UploadedFile::fake()->createWithContent('active.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')])
            ->assertUnprocessable();
        $this->assertDatabaseCount('newsletter_media', 0);
    }

    private function validPng(string $name): UploadedFile
    {
        $contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jzncAAAAASUVORK5CYII=', true);
        $this->assertNotFalse($contents);

        return UploadedFile::fake()->createWithContent($name, $contents);
    }
}
