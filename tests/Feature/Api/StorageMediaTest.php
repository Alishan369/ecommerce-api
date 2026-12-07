<?php

namespace Tests\Feature\Api;

use App\Support\StoredImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class StorageMediaTest extends TestCase
{
    use BuildsShop;
    use RefreshDatabase;

    private const SEEDED = 'banners/rHkJD7PQPjMxQxrARK3h5M1JwxVL22OqEFlHqSVH.webp';

    public function test_image_links_use_the_request_host_not_app_url(): void
    {
        Storage::fake('public');
        config(['app.url' => 'http://localhost']);

        $product = $this->product(['image' => self::SEEDED]);

        $this->getJson("https://api.shop.test/api/v1/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('data.image_url', 'https://api.shop.test/storage/'.self::SEEDED);
    }

    public function test_missing_files_get_no_link(): void
    {
        Storage::fake('public');

        $product = $this->product(['image' => 'products/gone.webp']);

        $this->getJson("/api/v1/products/{$product->slug}")->assertOk()->assertJsonPath('data.image_url', null);
        $this->assertFalse(StoredImage::exists('../.env'));
    }

    public function test_storage_route_serves_committed_media_when_the_volume_is_empty(): void
    {
        $this->get('/storage/'.self::SEEDED)->assertOk()->assertHeader('Cross-Origin-Resource-Policy', 'cross-origin');
        $this->get('/storage/banners/nope.webp')->assertNotFound();
        $this->get('/storage/../.env')->assertNotFound();
    }
}
