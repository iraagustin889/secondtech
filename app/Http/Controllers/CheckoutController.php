<?php

namespace App\Http\Controllers;

use App\Actions\CreateOrderAction;
use App\Exceptions\OrderUnavailableException;
use App\Exceptions\ShippingQuoteUnavailableException;
use App\Http\Requests\StoreCheckoutRequest;
use App\Models\Product;
use App\Models\ServiceFeeConfiguration;
use App\Services\ShippingQuoteService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CheckoutController extends Controller
{
    public function create(Request $request, Product $product, ShippingQuoteService $shippingQuotes): View
    {
        abort_unless($product->isPurchasable(), 404);
        abort_if($product->user_id === $request->user()->id, 403, 'Anda tidak dapat membeli produk milik sendiri.');

        $user = $request->user();
        $quantity = max(1, min((int) old('quantity', 1), $product->stock));
        $activeServiceFee = ServiceFeeConfiguration::active();
        $qrisServiceFee = ServiceFeeConfiguration::calculate((int) $product->price * $quantity);

        return view('checkout.create', [
            'product' => $product,
            'quantity' => $quantity,
            'recipient' => [
                'recipient_name' => old('recipient_name', $user?->name),
                'recipient_phone' => old('recipient_phone', $user?->phone),
                'recipient_address' => old('recipient_address', $user?->address),
                'recipient_location' => old('recipient_location', $user?->location),
            ],
            'qrisServiceFee' => $qrisServiceFee,
            'serviceFeeType' => $activeServiceFee?->type,
            'serviceFeeValue' => $activeServiceFee ? (float) $activeServiceFee->value : 0,
            'serviceFeeLabel' => $activeServiceFee
                ? ($activeServiceFee->type === 'percentage'
                    ? rtrim(rtrim(number_format((float) $activeServiceFee->value, 2, ',', '.'), '0'), ',').'%'
                    : 'Nominal')
                : null,
            'shippingConfigured' => $shippingQuotes->isConfigured()
                && filled($product->shipping_origin_id ?: config('services.rajaongkir.default_origin_id')),
        ]);
    }

    public function store(StoreCheckoutRequest $request, Product $product, CreateOrderAction $createOrder): RedirectResponse
    {
        $data = $request->validated();

        try {
            $order = $createOrder->handle($request->user(), $product, $data);
        } catch (ShippingQuoteUnavailableException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        } catch (OrderUnavailableException $exception) {
            return to_route('catalog.index')->with('error', $exception->getMessage());
        }

        return to_route('orders.show', $order)->with('success', 'Pesanan berhasil dibuat.');
    }

    public function destinations(Request $request, Product $product, ShippingQuoteService $shippingQuotes): JsonResponse
    {
        abort_unless($product->isPurchasable(), 404);

        $data = $request->validate(['search' => ['required', 'string', 'min:2', 'max:100']]);

        try {
            return response()->json(['data' => $shippingQuotes->destinations($data['search'])]);
        } catch (ShippingQuoteUnavailableException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function quotes(Request $request, Product $product, ShippingQuoteService $shippingQuotes): JsonResponse
    {
        abort_unless($product->isPurchasable(), 404);

        $data = $request->validate([
            'destination_id' => ['required', 'integer', 'min:1'],
            'destination_name' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        try {
            return response()->json(['data' => $shippingQuotes->quotes(
                $product,
                (int) $data['destination_id'],
                $data['destination_name'],
                min((int) $data['quantity'], $product->stock),
            )]);
        } catch (ShippingQuoteUnavailableException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}
