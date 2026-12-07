<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShippingMethod;
use App\Models\Category;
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
}
