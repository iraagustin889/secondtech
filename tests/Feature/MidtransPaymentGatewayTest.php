<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShippingMethod;
use App\Enums\ShippingStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shipping;
use App\Models\User;
use App\Services\MidtransGateway;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MidtransPaymentGatewayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.midtrans.server_key', 'SB-Mid-server-test');
        config()->set('services.midtrans.is_production', false);
    }

    public function test_buyer_is_redirected_to_midtrans_snap_with_the_selected_payment_method(): void
    {
        [$buyer, $order, $payment] = $this->makePendingOrder('qris');
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-123',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-123',
            ]),
        ]);

        $this->actingAs($buyer)
            ->post(route('orders.payment.gateway', $order))
            ->assertRedirect('https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-123');

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'gateway' => 'midtrans',
            'gateway_token' => 'snap-token-123',
        ]);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
            && $request['transaction_details']['gross_amount'] === (int) $order->total
            && $request['enabled_payments'] === ['gopay']);
    }

    public function test_valid_midtrans_notification_releases_the_order_to_escrow_processing(): void
    {
        [$buyer, $order, $payment] = $this->makePendingOrder('bank_transfer');
        $payment->update([
            'gateway' => 'midtrans',
            'gateway_order_id' => 'ST-ORDER-123',
        ]);

        $payload = [
            'transaction_status' => 'settlement',
            'transaction_id' => 'midtrans-transaction-123',
            'payment_type' => 'qris',
            'status_code' => '200',
            'gross_amount' => number_format((float) $order->total, 2, '.', ''),
            'order_id' => 'ST-ORDER-123',
        ];
        $payload['signature_key'] = hash('sha512', implode('', [
            $payload['order_id'],
            $payload['status_code'],
            $payload['gross_amount'],
            'SB-Mid-server-test',
        ]));

        $this->postJson(route('payments.midtrans.notification'), $payload)
            ->assertOk();

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Paid->value,
            'reference' => 'midtrans-transaction-123',
            'gateway_transaction_id' => 'midtrans-transaction-123',
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => OrderStatus::Paid->value,
        ]);
    }

    public function test_invalid_midtrans_notification_is_rejected(): void
    {
        [, $order, $payment] = $this->makePendingOrder('qris');
        $payment->update(['gateway' => 'midtrans', 'gateway_order_id' => 'ST-ORDER-INVALID']);

        $this->postJson(route('payments.midtrans.notification'), [
            'transaction_status' => 'settlement',
            'transaction_id' => 'midtrans-transaction-invalid',
            'status_code' => '200',
            'gross_amount' => number_format((float) $order->total, 2, '.', ''),
            'order_id' => 'ST-ORDER-INVALID',
            'signature_key' => 'invalid',
        ])->assertForbidden();

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => PaymentStatus::Pending->value]);
    }

    public function test_buyer_can_sync_successful_qris_status_directly_from_midtrans(): void
    {
        [$buyer, $order, $payment] = $this->makePendingOrder('qris');
        $payment->update([
            'gateway' => 'midtrans',
            'gateway_order_id' => 'ST-ORDER-SYNC',
        ]);
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/ST-ORDER-SYNC/status' => Http::response([
                'transaction_status' => 'settlement',
                'transaction_id' => 'midtrans-transaction-sync',
                'payment_type' => 'qris',
                'status_code' => '200',
                'gross_amount' => number_format((float) $order->total, 2, '.', ''),
                'settlement_time' => now()->toDateTimeString(),
            ]),
        ]);

        $this->actingAs($buyer)
            ->post(route('orders.payment.sync', $order))
            ->assertRedirectToRoute('orders.show', $order)
            ->assertSessionHas('success');

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Paid->value,
            'gateway_transaction_id' => 'midtrans-transaction-sync',
        ]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => OrderStatus::Paid->value]);
    }

    public function test_buyer_is_told_when_midtrans_rejects_the_server_key_during_status_sync(): void
    {
        [$buyer, $order, $payment] = $this->makePendingOrder('qris');
        $payment->update([
            'gateway' => 'midtrans',
            'gateway_order_id' => 'ST-ORDER-KEY-ERROR',
        ]);
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/ST-ORDER-KEY-ERROR/status' => Http::response([
                'error' => 'Access denied',
            ], 403),
        ]);

        $this->actingAs($buyer)
            ->post(route('orders.payment.sync', $order))
            ->assertRedirect()
            ->assertSessionHas('error', 'Midtrans menolak Server Key. Salin ulang Server Key yang sesuai dengan mode Sandbox/Production, lalu jalankan php artisan config:clear.');

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Pending->value,
        ]);
    }

    public function test_buyer_can_regenerate_a_pending_qris_transaction(): void
    {
        [$buyer, $order, $payment] = $this->makePendingOrder('qris');
        $payment->update([
            'gateway' => 'midtrans',
            'gateway_order_id' => 'ST-ORDER-RESTART',
            'gateway_token' => 'snap-token',
            'gateway_redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token',
            'gateway_transaction_id' => 'midtrans-transaction',
            'gateway_response' => ['transaction_status' => 'pending'],
        ]);

        $this->actingAs($buyer)
            ->post(route('orders.payment.gateway.restart', $order))
            ->assertRedirectToRoute('orders.show', $order)
            ->assertSessionHas('success');

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'gateway' => null,
            'gateway_order_id' => null,
            'gateway_token' => null,
            'gateway_redirect_url' => null,
            'gateway_transaction_id' => null,
        ]);
    }

    public function test_buyer_can_complete_qris_payment_in_local_audit_mode(): void
    {
        [$buyer, $order, $payment] = $this->makePendingOrder('qris');

        $this->actingAs($buyer)
            ->post(route('orders.payment.demo-complete', $order))
            ->assertRedirectToRoute('orders.show', $order)
            ->assertSessionHas('success');

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Paid->value,
            'gateway' => 'local_demo',
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => OrderStatus::Paid->value,
        ]);
    }

    public function test_buyer_sees_qris_demo_for_new_pending_order(): void
    {
        [$buyer, $order] = $this->makePendingOrder('qris');

        $this->actingAs($buyer)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('QRIS demo lokal')
            ->assertSee('Simulasikan pembayaran berhasil')
            ->assertDontSee('Tampilkan QRIS');
    }

    public function test_demo_payment_does_not_overwrite_existing_gateway_transaction(): void
    {
        [$buyer, $order, $payment] = $this->makePendingOrder('qris');
        $payment->update(['gateway' => 'midtrans', 'gateway_order_id' => 'ST-EXISTING']);

        $this->actingAs($buyer)->post(route('orders.payment.demo-complete', $order))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'gateway' => 'midtrans',
            'gateway_order_id' => 'ST-EXISTING',
            'status' => PaymentStatus::Pending->value,
        ]);
    }

    public function test_demo_payment_is_unavailable_with_production_midtrans(): void
    {
        [$buyer, $order, $payment] = $this->makePendingOrder('qris');
        config()->set('services.midtrans.is_production', true);

        $this->actingAs($buyer)->post(route('orders.payment.demo-complete', $order))->assertNotFound();

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => PaymentStatus::Pending->value]);
    }

    public function test_hosted_demo_displays_and_processes_simulated_payment_without_real_gateway(): void
    {
        app()['env'] = 'production';
        $this->withoutMiddleware(PreventRequestForgery::class);
        config()->set('app.demo_mode', true);
        [$buyer, $order, $payment] = $this->makePendingOrder('qris');

        $this->actingAs($buyer)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Simulasikan pembayaran berhasil')
            ->assertSee('Tidak ada uang yang diproses');

        $this->actingAs($buyer)->post(route('orders.payment.gateway', $order))->assertNotFound();
        $this->actingAs($buyer)->post(route('orders.payment.demo-complete', $order))
            ->assertRedirectToRoute('orders.show', $order);

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Paid->value,
            'gateway' => 'local_demo',
        ]);
    }

    public function test_hosted_demo_cannot_complete_payment_when_midtrans_is_production(): void
    {
        app()['env'] = 'production';
        $this->withoutMiddleware(PreventRequestForgery::class);
        config()->set('app.demo_mode', true);
        config()->set('services.midtrans.is_production', true);
        [$buyer, $order, $payment] = $this->makePendingOrder('qris');

        $this->actingAs($buyer)->post(route('orders.payment.demo-complete', $order))->assertNotFound();

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => PaymentStatus::Pending->value]);
    }

    public function test_other_buyer_cannot_complete_demo_payment(): void
    {
        [, $order, $payment] = $this->makePendingOrder('qris');

        $this->actingAs(User::factory()->create())
            ->post(route('orders.payment.demo-complete', $order))->assertForbidden();

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => PaymentStatus::Pending->value]);
    }

    public function test_midtrans_refund_is_sent_using_the_provider_transaction_id(): void
    {
        [, $order, $payment] = $this->makePendingOrder('qris');
        $payment->update([
            'gateway' => 'midtrans',
            'gateway_order_id' => 'ST-ORDER-REFUND',
            'gateway_transaction_id' => 'midtrans-transaction-refund',
            'status' => PaymentStatus::Paid,
        ]);
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/midtrans-transaction-refund/refund' => Http::response([
                'status_code' => '200',
                'transaction_status' => 'refund',
                'refund_key' => 'ST-REFUND-1',
            ]),
        ]);

        app(MidtransGateway::class)->refund($payment, (int) $order->total, 'Produk dikembalikan', 'ST-REFUND-1');

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.sandbox.midtrans.com/v2/midtrans-transaction-refund/refund'
            && $request['amount'] === (int) $order->total
            && $request['refund_key'] === 'ST-REFUND-1');
    }

    /**
     * @return array{0: User, 1: Order, 2: Payment}
     */
    private function makePendingOrder(string $method): array
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $product = Product::factory()->for($seller, 'seller')->for(Category::factory())->create([
            'price' => 1_000_000,
            'status' => 'reserved',
            'stock' => 0,
        ]);
        $order = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'subtotal' => 1_000_000,
            'service_fee' => 2_500,
            'shipping_cost' => 23_000,
            'total' => 1_025_500,
            'status' => OrderStatus::PendingPayment,
            'shipping_method' => ShippingMethod::Expedition,
            'recipient_name' => $buyer->name,
            'recipient_phone' => '08123456789',
            'recipient_address' => 'Jl. Contoh 1',
            'recipient_location' => 'Bandung',
        ]);
        $order->orderItems()->create(['product_id' => $product->id, 'price_snapshot' => $product->price, 'qty' => 1]);
        $payment = Payment::create(['order_id' => $order->id, 'method' => $method, 'status' => PaymentStatus::Pending]);
        Shipping::create(['order_id' => $order->id, 'method' => ShippingMethod::Expedition, 'status' => ShippingStatus::Selected, 'weight' => $product->weight]);

        return [$buyer, $order, $payment];
    }
}
