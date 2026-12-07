<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_buyer_and_seller_can_view_their_review_history(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $product = Product::factory()->for($seller, 'seller')->for(Category::factory())->create([
            'name' => 'Kamera Bekas',
            'status' => 'sold',
            'stock' => 0,
        ]);
        $order = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'status' => OrderStatus::Completed,
        ]);
        $order->orderItems()->create([
            'product_id' => $product->id,
            'price_snapshot' => $product->price,
            'qty' => 1,
        ]);
        Review::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'rating' => 5,
            'comment' => 'Barang sesuai deskripsi.',
        ]);

        $this->actingAs($buyer)
            ->get(route('reviews.index'))
            ->assertOk()
            ->assertSee('Ulasan yang saya tulis')
            ->assertSee('Kamera Bekas')
            ->assertSee('Barang sesuai deskripsi.');

        $this->actingAs($seller)
            ->get(route('reviews.index'))
            ->assertOk()
            ->assertSee('Ulasan untuk saya')
            ->assertSee($buyer->name)
            ->assertSee('Barang sesuai deskripsi.');
    }
}
