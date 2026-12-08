<?php

use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ServiceFeeController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\OrderHistoryController;
use App\Http\Controllers\OrderReceiptController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RefundRequestController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\Seller\DashboardController as SellerDashboardController;
use App\Http\Controllers\Seller\OrderController as SellerOrderController;
use App\Http\Controllers\Seller\ProductController;
use App\Http\Controllers\SellerNotificationController;
use App\Http\Controllers\SellerProfileController;
use App\Http\Middleware\DenyAdmin;
use Illuminate\Support\Facades\Route;

Route::get('/', [CatalogController::class, 'index'])->name('catalog.index');

// Katalog publik (Issue #4), tanpa login
Route::get('/products', [CatalogController::class, 'index'])->name('products.index');

// Detail produk (Issue #5), publik
Route::get('/products/{product}', [CatalogController::class, 'show'])->name('products.show');
Route::get('/sellers/{seller}', [SellerProfileController::class, 'show'])->name('sellers.show');

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware('guest')->group(function () {
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::post('/payments/midtrans/notification', [PaymentController::class, 'midtransNotification'])
    ->name('payments.midtrans.notification');

// Profil: semua user login (termasuk admin)
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/orders/{order}', [OrderHistoryController::class, 'show'])->name('orders.show');
});

// Transaksi pembeli: admin dilarang (hanya monitoring)
Route::middleware(['auth', DenyAdmin::class])->group(function () {
    Route::get('/chats', [ChatController::class, 'index'])->name('chats.index');
    Route::post('/products/{product}/chat', [ChatController::class, 'startFromProduct'])->name('chats.start.product');
    Route::post('/orders/{order}/chat', [ChatController::class, 'startFromOrder'])->name('chats.start.order');
    Route::get('/chats/{conversation}', [ChatController::class, 'show'])->name('chats.show');
    Route::post('/chats/{conversation}/messages', [ChatController::class, 'store'])
        ->middleware('throttle:60,1')
        ->name('chats.messages.store');

    Route::get('/products/{product}/checkout', [CheckoutController::class, 'create'])->name('checkout.create');
    Route::post('/products/{product}/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
    Route::get('/products/{product}/shipping/destinations', [CheckoutController::class, 'destinations'])->name('checkout.shipping.destinations');
    Route::get('/products/{product}/shipping/quotes', [CheckoutController::class, 'quotes'])->name('checkout.shipping.quotes');

    Route::get('/orders', [OrderHistoryController::class, 'index'])->name('orders.index');
    Route::get('/reviews', [ReviewController::class, 'index'])->name('reviews.index');
    Route::post('/orders/{order}/cancel', [OrderHistoryController::class, 'cancel'])->name('orders.cancel');
    Route::post('/orders/{order}/refund-requests', [RefundRequestController::class, 'store'])->name('orders.refund-requests.store');
    Route::post('/orders/{order}/payment', [PaymentController::class, 'submit'])->name('orders.payment.submit');
    Route::post('/orders/{order}/payment/gateway', [PaymentController::class, 'startGateway'])->name('orders.payment.gateway');
    Route::post('/orders/{order}/payment/gateway/restart', [PaymentController::class, 'restartGateway'])->name('orders.payment.gateway.restart');
    Route::post('/orders/{order}/payment/demo-complete', [PaymentController::class, 'completeDemoPayment'])->name('orders.payment.demo-complete');
    Route::post('/orders/{order}/payment/sync', [PaymentController::class, 'syncGatewayStatus'])->name('orders.payment.sync');
    Route::post('/orders/{order}/cod-confirmation', [OrderHistoryController::class, 'confirmCod'])->name('orders.cod.confirm');
    Route::get('/orders/{order}/tracking', [OrderHistoryController::class, 'tracking'])->name('orders.tracking');
    Route::post('/orders/{order}/received', OrderReceiptController::class)->name('orders.received');
    Route::post('/orders/{order}/review', [ReviewController::class, 'store'])->name('orders.review.store');
});

// Halaman admin, hanya untuk user login dengan role admin.
Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        // Dashboard (Issue #11)
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        // Manajemen pengguna (Issue #11)
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::patch('/users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
        Route::get('/products', [AdminProductController::class, 'index'])->name('products.index');
        Route::get('/products/{product}', [AdminProductController::class, 'show'])->name('products.show');
        Route::patch('/products/{product}/hide', [AdminProductController::class, 'hide'])->name('products.hide');
        Route::patch('/products/{product}/activate', [AdminProductController::class, 'activate'])->name('products.activate');

        // Log aktivitas admin (Issue #12)
        Route::get('/logs', [LogController::class, 'index'])->name('logs.index');

        // Pengaturan biaya layanan (Issue #13)
        Route::get('/service-fee', [ServiceFeeController::class, 'edit'])->name('service-fee.edit');
        Route::put('/service-fee', [ServiceFeeController::class, 'update'])->name('service-fee.update');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('/refund-requests', [RefundRequestController::class, 'index'])->name('refund-requests.index');

        // Kategori
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::patch('/categories/{category}/toggle', [CategoryController::class, 'toggle'])->name('categories.toggle');

        Route::post('/orders/{order}/payment/confirm', [PaymentController::class, 'confirm'])->name('orders.payment.confirm');
        Route::post('/orders/{order}/payment/reject', [PaymentController::class, 'reject'])->name('orders.payment.reject');
        Route::post('/refund-requests/{refundRequest}/approve', [RefundRequestController::class, 'approve'])->name('refund-requests.approve');
        Route::post('/refund-requests/{refundRequest}/reject', [RefundRequestController::class, 'reject'])->name('refund-requests.reject');
    });

// Halaman penjual: user login non-admin (admin hanya monitoring)
Route::middleware(['auth', DenyAdmin::class])
    ->prefix('seller')
    ->name('seller.')
    ->group(function () {
        Route::get('/', [SellerDashboardController::class, 'index'])->name('dashboard');
        // Daftar produk milik penjual
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        // Form tambah produk
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        // Simpan produk baru
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::patch('/products/{product}/toggle', [ProductController::class, 'toggle'])->name('products.toggle');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
        Route::get('/orders', [SellerOrderController::class, 'index'])->name('orders.index');
        Route::get('/notifications', [SellerNotificationController::class, 'index'])->name('notifications.index');
        Route::post('/orders/{order}/process', [SellerOrderController::class, 'process'])->name('orders.process');
        Route::post('/orders/{order}/shipment', [SellerOrderController::class, 'ship'])->name('orders.ship');
        Route::post('/orders/{order}/cod-agreement', [SellerOrderController::class, 'agreeCod'])->name('orders.cod.agree');
        Route::post('/orders/{order}/cod-confirmation', [SellerOrderController::class, 'confirmCod'])->name('orders.cod.confirm');
    });
