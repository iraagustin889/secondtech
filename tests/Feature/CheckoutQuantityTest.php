<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutQuantityTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_can_order_multiple_units_without_hiding_remaining_stock(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $product = Product::factory()->for($seller, 'seller')->for(Category::factory())->create([
            'price' => 250_000,
            'weight' => 400,
            'stock' => 5,
            'status' => 'active',
        ]);

        $this->actingAs($buyer)->post(route('checkout.store', $product), [
            'recipient_name' => 'Pembeli',
            'recipient_phone' => '08123456789',
            'recipient_address' => 'Jl. Contoh 1',
            'recipient_location' => 'Bandung',
            'quantity' => 3,
            'payment_method' => 'cod',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame(OrderStatus::CodRequested, $order->status);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'price_snapshot' => 250_000,
            'qty' => 3,
        ]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 2, 'status' => 'active']);
        $this->assertDatabaseHas('shippings', ['order_id' => $order->id, 'weight' => 1200]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $seller->id]);

        $this->actingAs($buyer)->post(route('orders.cancel', $order), ['reason' => 'Berubah pikiran'])
            ->assertRedirectToRoute('orders.show', $order);

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 5, 'status' => 'active']);
    }

    public function test_account_cannot_check_out_its_own_product(): void
    {
        $seller = User::factory()->create();
        $product = Product::factory()->for($seller, 'seller')->for(Category::factory())->create();

        $this->actingAs($seller)
            ->get(route('checkout.create', $product))
            ->assertForbidden();

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_full_cod_checkout_and_handover_ends_with_review(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $product = Product::factory()->for($seller, 'seller')->for(Category::factory())->create(['stock' => 1, 'status' => 'active']);

        $this->actingAs($buyer)->post(route('checkout.store', $product), [
            'recipient_name' => 'Pembeli', 'recipient_phone' => '08123456789',
            'recipient_address' => 'Jl. Contoh 1', 'recipient_location' => 'Bandung',
            'quantity' => 1, 'payment_method' => 'cod', 'shipping_method' => 'cod',
        ])->assertRedirect();
        $order = Order::query()->firstOrFail();

        $this->actingAs($seller)->get(route('seller.orders.index'))->assertOk()->assertSee($order->order_number);
        $this->actingAs($seller)->post(route('seller.orders.cod.agree', $order), [
            'cod_location' => 'Lobi kampus', 'cod_meeting_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertRedirectToRoute('orders.show', $order);
        $this->actingAs($buyer)->post(route('orders.cod.confirm', $order))->assertRedirectToRoute('orders.show', $order);
        $this->actingAs($seller)->post(route('seller.orders.cod.confirm', $order))->assertRedirectToRoute('orders.show', $order);
        $this->actingAs($buyer)->post(route('orders.review.store', $order), ['rating' => 5])->assertRedirectToRoute('orders.show', $order);

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => OrderStatus::Completed->value]);
        $this->assertDatabaseHas('reviews', ['order_id' => $order->id, 'buyer_id' => $buyer->id]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 0, 'status' => 'sold']);
    }

    public function test_demo_qris_checkout_can_be_disputed_and_refunded(): void
    {
        config()->set('services.midtrans.is_production', false);
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $product = Product::factory()->for($seller, 'seller')->for(Category::factory())->create(['stock' => 2, 'status' => 'active']);

        $this->actingAs($buyer)->post(route('checkout.store', $product), [
            'recipient_name' => 'Pembeli', 'recipient_phone' => '08123456789',
            'recipient_address' => 'Jl. Contoh 1', 'recipient_location' => 'Bandung',
            'quantity' => 1, 'payment_method' => 'qris', 'shipping_method' => 'cod',
        ])->assertRedirect();
        $order = Order::query()->firstOrFail();

        $this->actingAs($buyer)->post(route('orders.payment.demo-complete', $order))->assertRedirectToRoute('orders.show', $order);
        $this->actingAs($buyer)->post(route('orders.refund-requests.store', $order), [
            'reason' => 'Barang tidak sesuai', 'description' => 'Barang yang ditawarkan tidak sesuai.',
        ])->assertRedirectToRoute('orders.show', $order);
        $refund = $order->refundRequest()->firstOrFail();
        $this->actingAs($admin)->get(route('orders.show', $order))->assertOk()->assertSee('Barang tidak sesuai');
        $this->actingAs($admin)->post(route('admin.refund-requests.approve', $refund), [
            'resolution_note' => 'Pengembalian disetujui untuk demo.',
        ])->assertRedirectToRoute('admin.refund-requests.index');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => OrderStatus::Refunded->value]);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'gateway' => 'local_demo', 'status' => 'refunded']);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 2, 'status' => 'active']);
    }
}
