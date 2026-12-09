<?php

namespace Tests\Feature\Api;

use App\Models\ProductMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class ProductMediaTest extends TestCase
{
    use BuildsShop;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_admin_adds_photos_and_videos_and_the_product_page_shows_them(): void
    {
        $product = $this->product();
        $url = "/api/v1/admin/products/{$product->id}/media";

        $this->actingAs($this->customer(), 'sanctum');
        $this->postJson($url, ['files' => [UploadedFile::fake()->image('a.jpg')]])->assertForbidden();

        $this->actingAs($this->admin(), 'sanctum');
        $this->postJson($url, ['files' => [
            UploadedFile::fake()->image('front.jpg', 800, 1000),
            UploadedFile::fake()->create('spray.mp4', 500, 'video/mp4'),
            UploadedFile::fake()->image('box.png', 600, 600),
        ]])
            ->assertCreated()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.type', 'image')
            ->assertJsonPath('data.1.type', 'video')
            ->assertJsonPath('data.2.type', 'image');

        foreach (ProductMedia::all() as $media) {
            Storage::disk('public')->assertExists($media->path);
        }

        $this->getJson("/api/v1/products/{$product->slug}")
            ->assertOk()
            ->assertJsonCount(3, 'data.media')
            ->assertJsonPath('data.media.1.type', 'video');

        // Listings stay light: no gallery.
        $this->getJson('/api/v1/products')->assertOk()->assertJsonMissingPath('data.0.media');
    }

    public function test_reorder_and_delete(): void
    {
        $product = $this->product();
        $url = "/api/v1/admin/products/{$product->id}/media";
        $this->actingAs($this->admin(), 'sanctum');

        $ids = $this->postJson($url, ['files' => [
            UploadedFile::fake()->image('1.jpg'),
            UploadedFile::fake()->image('2.jpg'),
            UploadedFile::fake()->image('3.jpg'),
        ]])->json('data.*.id');

        $this->putJson("$url/order", ['ids' => [$ids[2], $ids[0], $ids[1]]])
            ->assertOk()
            ->assertJsonPath('data.0.id', $ids[2])
            ->assertJsonPath('data.2.id', $ids[1]);

        $path = ProductMedia::find($ids[0])->path;
        $this->deleteJson("$url/{$ids[0]}")->assertOk()->assertJsonCount(2, 'data');
        Storage::disk('public')->assertMissing($path);

        // Another product's media can't be touched through this product.
        $other = $this->product();
        $this->deleteJson("/api/v1/admin/products/{$other->id}/media/{$ids[1]}")->assertNotFound();
        $this->putJson("/api/v1/admin/products/{$other->id}/media/order", ['ids' => [$ids[1]]])->assertStatus(422);
    }

    public function test_validation(): void
    {
        $product = $this->product();
        $url = "/api/v1/admin/products/{$product->id}/media";
        $this->actingAs($this->admin(), 'sanctum');

        $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors('files');
        $this->postJson($url, ['files' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])
            ->assertStatus(422)->assertJsonValidationErrors('files.0');
        $this->postJson($url, ['files' => [UploadedFile::fake()->create('big.mp4', 21000, 'video/mp4')]])
            ->assertStatus(422)->assertJsonValidationErrors('files.0');

        for ($i = 0; $i < ProductMedia::MAX_PER_PRODUCT; $i++) {
            $product->media()->create(['type' => 'image', 'path' => "products/media/{$i}.webp", 'sort_order' => $i]);
        }
        $this->postJson($url, ['files' => [UploadedFile::fake()->image('extra.jpg')]])
            ->assertStatus(422)->assertJsonValidationErrors('files');
    }
}
