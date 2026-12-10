<?php

namespace Tests\Feature\Api;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use BuildsShop;
    use RefreshDatabase;

    public function test_customer_rates_a_product_and_the_average_updates(): void
    {
        $product = $this->product();
        $url = "/api/v1/products/{$product->slug}/reviews";

        $this->postJson($url, ['rating' => 5])->assertUnauthorized();

        $this->actingAs($this->customer(['name' => 'Asha Patel']), 'sanctum');
        $this->postJson($url, ['rating' => 6])->assertStatus(422);
        $this->postJson($url, ['rating' => 5, 'title' => 'Lovely', 'comment' => 'Lasts all day.'])
            ->assertCreated()
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.author', 'Asha')
            ->assertJsonPath('data.verified_purchase', false)
            ->assertJsonPath('product_rating.count', 1);

        // Posting again updates the same review instead of adding another.
        $this->postJson($url, ['rating' => 3])->assertOk();

        $this->actingAs($this->customer(), 'sanctum');
        $this->postJson($url, ['rating' => 4])->assertCreated()->assertJsonPath('product_rating.average', 3.5);

        $this->getJson($url)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('summary.average', 3.5)
            ->assertJsonPath('summary.count', 2)
            ->assertJsonPath('summary.breakdown.4', 1)
            ->assertJsonPath('summary.breakdown.3', 1)
            ->assertJsonPath('summary.breakdown.5', 0);

        $this->getJson("/api/v1/products/{$product->slug}")
            ->assertJsonPath('data.rating.average', 3.5)
            ->assertJsonPath('data.rating.count', 2);

        $this->getJson("$url/mine")->assertOk()->assertJsonPath('data.rating', 4);
        $this->deleteJson($url)->assertOk()->assertJsonPath('product_rating.count', 1);
        $this->getJson("$url/mine")->assertOk()->assertJsonPath('data', null);
        $this->assertEquals(3.0, (float) $product->fresh()->rating_avg);
    }

    public function test_delivered_order_marks_the_review_as_verified(): void
    {
        $product = $this->product();
        $customer = $this->customer();
        $order = Order::create([
            'user_id' => $customer->id, 'order_number' => 'ORD-20261201-ABCDEFGH', 'email' => $customer->email,
            'shipping_name' => 'C', 'shipping_phone' => '9876543210', 'shipping_address_line' => 'Somewhere 1',
            'shipping_city' => 'Pune', 'shipping_state' => 'Maharashtra', 'shipping_pincode' => '411001',
            'subtotal' => 800, 'total' => 800, 'status' => 'delivered', 'payment_method' => 'cod', 'placed_at' => now(),
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'product_name' => $product->name, 'product_sku' => $product->sku,
            'unit_price' => 800, 'quantity' => 1, 'subtotal' => 800,
        ]);

        $this->actingAs($customer, 'sanctum');
        $this->postJson("/api/v1/products/{$product->slug}/reviews", ['rating' => 4])
            ->assertCreated()
            ->assertJsonPath('data.verified_purchase', true);
    }

    public function test_products_sort_by_rating_and_admin_can_remove_reviews(): void
    {
        $low = $this->product(['name' => 'Low']);
        $high = $this->product(['name' => 'High']);

        $this->actingAs($this->customer(), 'sanctum');
        $this->postJson("/api/v1/products/{$low->slug}/reviews", ['rating' => 2])->assertCreated();
        $this->postJson("/api/v1/products/{$high->slug}/reviews", ['rating' => 5])->assertCreated();

        $this->getJson('/api/v1/products?sort=rating')->assertOk()->assertJsonPath('data.0.slug', $high->slug);

        $this->getJson('/api/v1/admin/reviews')->assertForbidden();

        $this->actingAs($this->admin(), 'sanctum');
        $id = $this->getJson('/api/v1/admin/reviews')->assertOk()->assertJsonCount(2, 'data')->json('data.0.id');
        $this->getJson('/api/v1/admin/reviews?rating=5')->assertJsonCount(1, 'data')->assertJsonPath('data.0.product.slug', $high->slug);
        $this->getJson('/api/v1/admin/reviews?search=Low')->assertJsonCount(1, 'data')->assertJsonPath('data.0.product.slug', $low->slug);
        $this->getJson('/api/v1/admin/reviews?max_rating=2')->assertJsonCount(1, 'data')->assertJsonPath('data.0.rating', 2);
        $this->getJson('/api/v1/admin/reviews?verified=1')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/reviews')
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.low', 1)
            ->assertJsonStructure(['data' => [['customer' => ['name', 'email']]]]);
        $this->deleteJson("/api/v1/admin/reviews/{$id}")->assertOk();
        $this->getJson('/api/v1/admin/reviews')->assertJsonCount(1, 'data');
    }

    public function test_inactive_product_has_no_public_reviews(): void
    {
        $product = $this->product(['is_active' => false]);

        $this->getJson("/api/v1/products/{$product->slug}/reviews")->assertNotFound();
    }
}
