<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShippingStatus;
use App\Exceptions\PaymentGatewayException;
use App\Http\Requests\RejectPaymentRequest;
use App\Http\Requests\SubmitPaymentRequest;
use App\Models\AdminLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shipping;
use App\Services\MidtransGateway;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PaymentController extends Controller
{
    public function index(): View
    {
        $payments = Payment::query()
            ->where('status', PaymentStatus::Submitted->value)
            ->with(['order.buyer'])
            ->latest('submitted_at')
            ->paginate(15);

        return view('admin.payments.index', compact('payments'));
    }

    public function submit(SubmitPaymentRequest $request, Order $order): RedirectResponse
    {
        Gate::authorize('submitPayment', $order);

        $payment = $order->payment;

        if ($payment?->status !== PaymentStatus::Pending) {
            return back()->with('error', 'Pembayaran ini tidak dapat dikirim ulang.');
        }

        $payment->update([
            'reference' => $request->validated('reference'),
            'status' => PaymentStatus::Submitted,
            'submitted_at' => now(),
        ]);

        return to_route('orders.show', $order)->with('success', 'Referensi pembayaran dikirim dan menunggu verifikasi admin.');
    }

    public function confirm(Order $order): RedirectResponse
    {
        Gate::authorize('verifyPayment', $order);

        if ($order->status !== OrderStatus::PendingPayment || $order->payment?->status !== PaymentStatus::Submitted) {
            return to_route('admin.payments.index')->with('error', 'Pembayaran ini sudah diproses atau belum dikirim oleh pembeli.');
        }

        $this->markAsPaid($order, PaymentStatus::Submitted, auth()->id());

        return to_route('orders.show', $order)->with('success', 'Pembayaran dikonfirmasi. Pesanan siap diproses penjual.');
    }

    public function startGateway(Order $order, MidtransGateway $midtrans): RedirectResponse
    {
        abort_if(config('app.demo_mode'), 404);
        Gate::authorize('submitPayment', $order);

        $payment = $order->payment;

        if ($payment?->status !== PaymentStatus::Pending) {
            return back()->with('error', 'Pembayaran ini tidak dapat dibuat ulang.');
        }

        if ($payment->method !== 'qris') {
            return back()->with('error', 'Hanya pembayaran QRIS Universal yang dapat diproses melalui gerbang pembayaran.');
        }

        if (filled($payment->gateway_redirect_url)) {
            return redirect()->away($payment->gateway_redirect_url);
        }

        try {
            $transaction = $midtrans->createSnapTransaction($order);
        } catch (PaymentGatewayException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $payment->update([
            'gateway' => 'midtrans',
            'gateway_order_id' => $transaction['order_id'],
            'gateway_token' => $transaction['token'],
            'gateway_redirect_url' => $transaction['redirect_url'],
        ]);

        return redirect()->away($transaction['redirect_url']);
    }

    public function restartGateway(Order $order): RedirectResponse
    {
        abort_if(config('app.demo_mode'), 404);
        Gate::authorize('submitPayment', $order);

        $payment = $order->payment;

        if ($payment?->status !== PaymentStatus::Pending || $payment->method !== 'qris' || $payment->gateway !== 'midtrans') {
            return back()->with('error', 'QRIS ini tidak dapat dibuat ulang.');
        }

        $payment->update([
            'gateway' => null,
            'gateway_order_id' => null,
            'gateway_token' => null,
            'gateway_redirect_url' => null,
            'gateway_transaction_id' => null,
            'gateway_response' => null,
        ]);

        return to_route('orders.show', $order)->with('success', 'QRIS lama telah dibatalkan. Klik Tampilkan QRIS untuk membuat QRIS demo yang baru.');
    }

    public function completeDemoPayment(Order $order): RedirectResponse
    {
        abort_unless((app()->environment(['local', 'testing']) || config('app.demo_mode')) && ! config('services.midtrans.is_production'), 404);

        Gate::authorize('submitPayment', $order);

        $payment = $order->payment;

        if ($payment?->status !== PaymentStatus::Pending || $payment->method !== 'qris') {
            return back()->with('error', 'Pembayaran demo ini sudah tidak dapat diproses.');
        }

        if (filled($payment->gateway)) {
            return back()->with('error', 'Pesanan ini memiliki transaksi gateway. Buat pesanan baru untuk menggunakan QRIS demo.');
        }

        $transactionId = 'demo-qris-'.bin2hex(random_bytes(8));

        try {
            $this->markAsPaid(
                $order,
                PaymentStatus::Pending,
                null,
                $transactionId,
                [
                    'gateway' => 'local_demo',
                    'gateway_order_id' => 'DEMO-'.$order->id.'-'.strtoupper(bin2hex(random_bytes(4))),
                    'gateway_token' => null,
                    'gateway_redirect_url' => null,
                    'gateway_transaction_id' => $transactionId,
                    'gateway_response' => [
                        'transaction_status' => 'settlement',
                        'transaction_id' => $transactionId,
                        'payment_type' => 'qris_demo',
                        'status_code' => '200',
                        'gross_amount' => number_format((float) $order->total, 2, '.', ''),
                        'settlement_time' => now()->toDateTimeString(),
                    ],
                ],
            );
        } catch (HttpException) {
            return back()->with('error', 'Status pesanan sudah berubah. Muat ulang halaman untuk melihat status terbaru.');
        }

        return to_route('orders.show', $order)->with('success', 'Pembayaran demo berhasil. Pesanan dapat dilanjutkan untuk mengaudit alur penjual dan pembeli.');
    }

    public function syncGatewayStatus(Order $order, MidtransGateway $midtrans): RedirectResponse
    {
        abort_if(config('app.demo_mode'), 404);
        Gate::authorize('submitPayment', $order);

        $payment = $order->payment;

        if ($payment?->method !== 'qris' || $payment->gateway !== 'midtrans') {
            return back()->with('error', 'Pesanan ini belum memiliki transaksi QRIS Midtrans yang dapat dicek.');
        }

        try {
            $payload = $midtrans->transactionStatus($payment);
        } catch (PaymentGatewayException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        if (number_format((float) $order->total, 2, '.', '') !== number_format((float) ($payload['gross_amount'] ?? 0), 2, '.', '')) {
            return back()->with('error', 'Nominal dari Midtrans tidak sesuai dengan total pesanan.');
        }

        $gatewayData = [
            'gateway_transaction_id' => $payload['transaction_id'] ?? null,
            'gateway_response' => Arr::only($payload, [
                'transaction_status',
                'transaction_id',
                'payment_type',
                'status_code',
                'gross_amount',
                'settlement_time',
                'fraud_status',
            ]),
        ];

        if (! $midtrans->isSuccessful($payload)) {
            $payment->update($gatewayData);

            return back()->with('error', 'Pembayaran QRIS belum berhasil di Midtrans. Selesaikan pembayaran Sandbox terlebih dahulu, lalu cek kembali.');
        }

        try {
            $this->markAsPaid(
                $order,
                PaymentStatus::Pending,
                null,
                (string) ($payload['transaction_id'] ?? $payment->gateway_order_id),
                $gatewayData,
            );
        } catch (HttpException) {
            return back()->with('error', 'Status pesanan sudah berubah. Muat ulang halaman untuk melihat status terbaru.');
        }

        return to_route('orders.show', $order)->with('success', 'Pembayaran QRIS berhasil diverifikasi langsung dari Midtrans.');
    }

    public function midtransNotification(Request $request, MidtransGateway $midtrans): JsonResponse
    {
        abort_if(config('app.demo_mode'), 404);
        $payload = $request->json()->all();

        if (! is_array($payload) || ! $midtrans->hasValidSignature($payload)) {
            return response()->json(['message' => 'Signature pembayaran tidak valid.'], 403);
        }

        $payment = Payment::query()
            ->with('order')
            ->where('gateway', 'midtrans')
            ->where('gateway_order_id', (string) ($payload['order_id'] ?? ''))
            ->first();

        if (! $payment?->order) {
            return response()->json(['message' => 'Pesanan pembayaran tidak ditemukan.'], 404);
        }

        if (number_format((float) $payment->order->total, 2, '.', '') !== number_format((float) ($payload['gross_amount'] ?? 0), 2, '.', '')) {
            return response()->json(['message' => 'Nominal pembayaran tidak sesuai.'], 422);
        }

        $gatewayData = [
            'gateway_transaction_id' => $payload['transaction_id'] ?? null,
            'gateway_response' => Arr::only($payload, [
                'transaction_status',
                'transaction_id',
                'payment_type',
                'status_code',
                'gross_amount',
                'settlement_time',
                'fraud_status',
            ]),
        ];

        if (! $midtrans->isSuccessful($payload)) {
            $payment->update($gatewayData);

            return response()->json(['message' => 'Status pembayaran dicatat.']);
        }

        try {
            $this->markAsPaid(
                $payment->order,
                PaymentStatus::Pending,
                null,
                (string) ($payload['transaction_id'] ?? $payment->gateway_order_id),
                $gatewayData,
            );
        } catch (HttpException) {
            // Notifikasi Midtrans dapat dikirim ulang. Status yang sudah sukses tetap dianggap berhasil.
        }

        return response()->json(['message' => 'Pembayaran berhasil diproses.']);
    }

    public function reject(RejectPaymentRequest $request, Order $order): RedirectResponse
    {
        Gate::authorize('verifyPayment', $order);

        if ($order->status !== OrderStatus::PendingPayment || $order->payment?->status !== PaymentStatus::Submitted) {
            return to_route('admin.payments.index')->with('error', 'Pembayaran ini sudah diproses atau belum dikirim oleh pembeli.');
        }

        $reason = $request->validated('failure_reason');

        DB::transaction(function () use ($order, $reason): void {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $payment = Payment::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status !== OrderStatus::PendingPayment || $payment->status !== PaymentStatus::Submitted) {
                abort(422, 'Pembayaran belum siap untuk ditolak atau sudah diproses.');
            }

            $payment->update([
                'status' => PaymentStatus::Failed,
                'failure_reason' => $reason,
                'verified_by' => auth()->id(),
            ]);
            $lockedOrder->update([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
            ]);
            Shipping::query()->where('order_id', $lockedOrder->id)->update(['status' => ShippingStatus::Cancelled]);

            foreach ($lockedOrder->orderItems as $item) {
                $product = Product::query()->lockForUpdate()->find($item->product_id);

                if ($product) {
                    $product->update([
                        'stock' => $product->stock + $item->qty,
                        'status' => $product->status === 'hidden' ? 'hidden' : 'active',
                    ]);
                }
            }

            AdminLog::record('reject_payment', 'order', $lockedOrder->id, $reason);
        });

        return to_route('admin.payments.index')->with('status', 'Pembayaran ditolak dan produk dikembalikan ke katalog.');
    }

    private function markAsPaid(
        Order $order,
        PaymentStatus $expectedPaymentStatus,
        ?int $verifiedBy,
        ?string $reference = null,
        array $extraPaymentData = [],
    ): void {
        DB::transaction(function () use ($order, $expectedPaymentStatus, $verifiedBy, $reference, $extraPaymentData): void {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $payment = Payment::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status === OrderStatus::Paid && $payment->status === PaymentStatus::Paid) {
                return;
            }

            if ($lockedOrder->status !== OrderStatus::PendingPayment || $payment->status !== $expectedPaymentStatus) {
                abort(422, 'Pembayaran belum siap untuk diproses atau sudah diproses.');
            }

            if (($extraPaymentData['gateway'] ?? null) === 'local_demo' && filled($payment->gateway)) {
                abort(422, 'Transaksi gateway sudah dibuat.');
            }

            $paymentData = array_merge([
                'status' => PaymentStatus::Paid,
                'paid_at' => now(),
                'verified_by' => $verifiedBy,
            ], $extraPaymentData);

            if ($reference !== null) {
                $paymentData['reference'] = $reference;
                $paymentData['submitted_at'] = now();
            }

            $payment->update($paymentData);
            $lockedOrder->update(['status' => OrderStatus::Paid]);

            // Produk tetap berstatus reserved sampai pembeli mengonfirmasi pesanan selesai.
            // Ini menjaga dana dan stok dalam alur rekber lokal.
        });
    }
}
