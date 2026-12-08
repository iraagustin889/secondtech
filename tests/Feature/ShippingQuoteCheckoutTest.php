<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShippingMethod;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShippingQuoteCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.rajaongkir.key', 'rajaongkir-test-key');
        config()->set('services.rajaongkir.base_url', 'https://rajaongkir.test/api/v1');
    }

    public function test_buyer_can_select_an_official_shipping_quote_at_checkout(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $product = Product::factory()->for($seller, 'seller')->for(Category::factory())->create([
            'price' => 1_000_000,
            'weight' => 500,
            'stock' => 2,
            'shipping_origin_id' => 123,
        ]);
        Http::fake([
            'https://rajaongkir.test/api/v1/calculate/domestic-cost' => Http::response([
                'meta' => ['status' => 'success'],
                'data' => [[
                    'code' => 'jne',
                    'service' => 'REG',
                    'cost' => 23_000,
                    'etd' => '2-3 hari',
                ]],
            ]),
        ]);

        $this->actingAs($buyer)->post(route('checkout.store', $product), [
            'recipient_name' => 'Pembeli',
            'recipient_phone' => '08123456789',
            'recipient_address' => 'Jl. Contoh 1',
            'recipient_location' => 'Bandung',
            'quantity' => 2,
            'payment_method' => 'qris',
            'shipping_method' => 'expedition',
            'destination_id' => 456,
            'destination_name' => 'Bandung, Jawa Barat',
            'courier' => 'jne',
            'service' => 'REG',
        ])->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'subtotal' => 2_000_000,
            'shipping_cost' => 23_000,
            'total' => 2_023_000,
            'status' => OrderStatus::PendingPayment->value,
            'shipping_method' => ShippingMethod::Expedition->value,
        ]);
        $this->assertDatabaseHas('payments', ['method' => 'qris', 'status' => PaymentStatus::Pending->value]);
        $this->assertDatabaseHas('shippings', [
            'method' => ShippingMethod::Expedition->value,
            'courier' => 'jne',
            'service' => 'REG',
            'destination_id' => 456,
            'cost' => 23_000,
        ]);
    }

    public function test_shipping_destination_endpoint_returns_official_locations(): void
    {
        $buyer = User::factory()->create();
        $product = Product::factory()->for(User::factory(), 'seller')->for(Category::factory())->create();
        Http::fake([
            'https://rajaongkir.test/api/v1/destination/domestic-destination*' => Http::response([
                'meta' => ['status' => 'success'],
                'data' => [['id' => 456, 'label' => 'Bandung, Jawa Barat']],
            ]),
        ]);

        $this->actingAs($buyer)
            ->getJson(route('checkout.shipping.destinations', ['product' => $product, 'search' => 'Bandung']))
            ->assertOk()
            ->assertJsonPath('data.0.id', 456)
            ->assertJsonPath('data.0.name', 'Bandung, Jawa Barat');
    }

    public function test_full_demo_expedition_order_reaches_review(): void
    {
        config()->set('services.midtrans.is_production', false);
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $product = Product::factory()->for($seller, 'seller')->for(Category::factory())->create([
            'price' => 500_000, 'weight' => 500, 'stock' => 3, 'status' => 'active', 'shipping_origin_id' => 123,
        ]);
        Http::fake([
            'https://rajaongkir.test/api/v1/calculate/domestic-cost' => Http::response([
                'meta' => ['status' => 'success'],
                'data' => [['code' => 'jne', 'service' => 'REG', 'cost' => 23_000, 'etd' => '2-3 hari']],
            ]),
        ]);

        $this->actingAs($buyer)->post(route('checkout.store', $product), [
            'recipient_name' => 'Penerima Demo', 'recipient_phone' => '08123456789',
            'recipient_address' => 'Jalan Penerima 123', 'recipient_location' => 'Bandung',
            'quantity' => 2, 'payment_method' => 'qris', 'shipping_method' => 'expedition',
            'destination_id' => 456, 'destination_name' => 'Bandung, Jawa Barat',
            'courier' => 'jne', 'service' => 'REG',
        ])->assertRedirect();
        $order = Order::query()->firstOrFail();
        $this->actingAs($buyer)->post(route('orders.payment.demo-complete', $order))->assertRedirectToRoute('orders.show', $order);
        $this->actingAs($seller)->get(route('orders.show', $order))->assertOk()->assertSee('Jalan Penerima 123');
        $this->actingAs($seller)->post(route('seller.orders.process', $order))->assertRedirectToRoute('orders.show', $order);
        $this->actingAs($seller)->post(route('seller.orders.ship', $order), ['resi' => 'JNE-DEMO-123'])->assertRedirectToRoute('orders.show', $order);
        $this->actingAs($buyer)->get(route('orders.show', $order))->assertOk()->assertSee('JNE-DEMO-123');
        $this->actingAs($buyer)->post(route('orders.received', $order))->assertRedirectToRoute('orders.show', $order);
        $this->actingAs($buyer)->post(route('orders.review.store', $order), ['rating' => 5, 'comment' => 'Produk sesuai'])->assertRedirectToRoute('orders.show', $order);

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => OrderStatus::Completed->value]);
        $this->assertDatabaseHas('reviews', ['order_id' => $order->id, 'rating' => 5, 'seller_id' => $seller->id]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 1, 'status' => 'active']);
    }
}
