<?php

use App\Http\Controllers\Api\Admin\AddonCategoryController;
use App\Http\Controllers\Api\Admin\AddOnController;
use App\Http\Controllers\Api\Admin\BannerController;
use App\Http\Controllers\Api\Admin\ComboController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\EmployeeController;
use App\Http\Controllers\Api\Admin\MediaController;
use App\Http\Controllers\Api\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\Admin\ProductCategoryController;
use App\Http\Controllers\Api\Admin\ProductController;
use App\Http\Controllers\Api\Admin\SizeController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Customer\CartController;
use App\Http\Controllers\Api\Customer\CatalogController;
use App\Http\Controllers\Api\Customer\OrderController;
use App\Http\Controllers\Api\Customer\PaymentController;
use App\Http\Controllers\Api\Customer\ProfileController;
use App\Http\Controllers\Api\Customer\ShippingInfoController;
use App\Http\Controllers\Api\Delivery\OrderController as DeliveryOrderController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function (): JsonResponse {
    try {
        DB::connection()->getPdo();

        return response()->json([
            'status' => 'ok',
            'database' => DB::getDriverName(),
        ]);
    } catch (Throwable $e) {
        return response()->json([
            'status' => 'error',
            'message' => 'Database connection failed.',
        ], 503);
    }
})->name('api.health');

Route::post('/login', [AuthController::class, 'login'])->name('api.login');
Route::post('/register', [AuthController::class, 'register'])->name('api.register');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
    ->middleware('throttle:10,1')
    ->name('api.password.forgot');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])
    ->middleware('throttle:10,1')
    ->name('api.password.reset');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');
    Route::get('/user', function (Request $request): JsonResponse {
        $account = $request->user()->load('role:role_id,role_name');

        return response()->json([
            'account_id' => $account->account_id,
            'role_id' => (int) $account->role_id,
            'email' => $account->email,
            'username' => $account->username,
            'role_name' => $account->role?->role_name,
            'point' => (int) $account->point,
        ]);
    })->name('api.user');
});

// Public Customer Catalog APIs (cached + ETag)
Route::prefix('customer')->name('api.customer.')->group(function (): void {
    Route::get('/catalog', [CatalogController::class, 'catalog'])->name('catalog');
    Route::get('/categories', [CatalogController::class, 'categories'])->name('categories');
    Route::get('/products', [CatalogController::class, 'products'])->name('products.index');
    Route::get('/products/{productId}', [CatalogController::class, 'showProduct'])
        ->whereNumber('productId')
        ->name('products.show');
    Route::get('/combos', [CatalogController::class, 'combos'])->name('combos.index');
    Route::get('/combos/{comboId}', [CatalogController::class, 'showCombo'])
        ->whereNumber('comboId')
        ->name('combos.show');
    Route::get('/addons', [CatalogController::class, 'addons'])->name('addons.index');
    Route::get('/payment-methods', [CatalogController::class, 'paymentMethods'])->name('payment-methods');
    Route::get('/banner', [CatalogController::class, 'activeBanner'])->name('banner.active');

    // Authenticated Customer APIs
    Route::middleware(['auth:sanctum', 'customer'])->group(function (): void {
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

        Route::get('/shipping-infos', [ShippingInfoController::class, 'index'])->name('shipping-infos.index');
        Route::post('/shipping-infos', [ShippingInfoController::class, 'store'])->name('shipping-infos.store');
        Route::put('/shipping-infos/{infoId}', [ShippingInfoController::class, 'update'])
            ->whereNumber('infoId')
            ->name('shipping-infos.update');
        Route::delete('/shipping-infos/{infoId}', [ShippingInfoController::class, 'destroy'])
            ->whereNumber('infoId')
            ->name('shipping-infos.destroy');

        Route::get('/cart', [CartController::class, 'show'])->name('cart.show');
        Route::post('/cart/items', [CartController::class, 'addItem'])->name('cart.items.add');
        Route::post('/cart/sync', [CartController::class, 'sync'])->name('cart.sync');
        Route::put('/cart/items/{cartDetailId}', [CartController::class, 'updateItem'])
            ->whereNumber('cartDetailId')
            ->name('cart.items.update');
        Route::delete('/cart/items/{cartDetailId}', [CartController::class, 'removeItem'])
            ->whereNumber('cartDetailId')
            ->name('cart.items.remove');
        Route::delete('/cart', [CartController::class, 'clear'])->name('cart.clear');

        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
        Route::get('/orders/{orderId}', [OrderController::class, 'show'])
            ->whereNumber('orderId')
            ->name('orders.show');
        Route::post('/orders/{orderId}/cancel', [OrderController::class, 'cancel'])
            ->whereNumber('orderId')
            ->name('orders.cancel');
        Route::post('/orders/{orderId}/rating', [OrderController::class, 'rate'])
            ->whereNumber('orderId')
            ->name('orders.rate');
        Route::get('/orders/{orderId}/payment-status', [PaymentController::class, 'status'])
            ->whereNumber('orderId')
            ->name('orders.payment-status');
        Route::post('/orders/{orderId}/demo-pay', [PaymentController::class, 'demoPay'])
            ->whereNumber('orderId')
            ->name('orders.demo-pay');
    });
});

// Public MoMo Payment Gateway IPN (Verified via HMAC-SHA256)
Route::prefix('payments')->name('api.payments.')->group(function (): void {
    Route::post('/momo/ipn', [PaymentController::class, 'momoIpn'])->name('momo.ipn');
});

// Authenticated Admin APIs
Route::prefix('admin')
    ->name('api.admin.')
    ->middleware(['auth:sanctum', 'admin'])
    ->group(function (): void {
        // Dashboard Overview (KPIs, Revenue Chart, Payment Breakdown, Top Items, Live Queue)
        Route::get('/dashboard', [DashboardController::class, 'overview'])->name('dashboard');

        // Store Orders Management
        Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{orderId}', [AdminOrderController::class, 'show'])
            ->whereNumber('orderId')
            ->name('orders.show');
        Route::patch('/orders/{orderId}/status', [AdminOrderController::class, 'updateStatus'])
            ->whereNumber('orderId')
            ->name('orders.status');
        Route::patch('/orders/{orderId}/assign-shipper', [AdminOrderController::class, 'assignShipper'])
            ->whereNumber('orderId')
            ->name('orders.assign-shipper');

        // Staff Account Management (Admin & Delivery Staff / Shipper)
        Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
        Route::get('/employees/{accountId}', [EmployeeController::class, 'show'])
            ->whereNumber('accountId')
            ->name('employees.show');
        Route::put('/employees/{accountId}', [EmployeeController::class, 'update'])
            ->whereNumber('accountId')
            ->name('employees.update');
        Route::delete('/employees/{accountId}', [EmployeeController::class, 'destroy'])
            ->whereNumber('accountId')
            ->name('employees.destroy');

        // General Catalog & Banner Image Upload
        Route::post('/uploads/image', [MediaController::class, 'uploadImage'])->name('uploads.image');

        // Homepage Banner Studio Settings
        Route::get('/banners', [BannerController::class, 'index'])->name('banners.index');
        Route::post('/banners', [BannerController::class, 'store'])->name('banners.store');
        Route::post('/banners/upload-image', [BannerController::class, 'uploadImage'])->name('banners.upload-image');
        Route::get('/banners/{bannerId}', [BannerController::class, 'show'])
            ->whereNumber('bannerId')
            ->name('banners.show');
        Route::put('/banners/{bannerId}', [BannerController::class, 'update'])
            ->whereNumber('bannerId')
            ->name('banners.update');
        Route::post('/banners/{bannerId}/activate', [BannerController::class, 'activate'])
            ->whereNumber('bannerId')
            ->name('banners.activate');
        Route::delete('/banners/{bannerId}', [BannerController::class, 'destroy'])
            ->whereNumber('bannerId')
            ->name('banners.destroy');

        // Catalog: Product Categories & Sizes
        Route::get('/categories', [ProductCategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [ProductCategoryController::class, 'store'])->name('categories.store');
        Route::put('/categories/{categoryId}', [ProductCategoryController::class, 'update'])
            ->whereNumber('categoryId')
            ->name('categories.update');
        Route::delete('/categories/{categoryId}', [ProductCategoryController::class, 'destroy'])
            ->whereNumber('categoryId')
            ->name('categories.destroy');

        Route::get('/sizes', [SizeController::class, 'index'])->name('sizes.index');
        Route::post('/sizes', [SizeController::class, 'store'])->name('sizes.store');

        // Catalog: Products Management
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{productId}', [ProductController::class, 'show'])
            ->whereNumber('productId')
            ->name('products.show');
        Route::put('/products/{productId}', [ProductController::class, 'update'])
            ->whereNumber('productId')
            ->name('products.update');
        Route::patch('/products/{productId}/status', [ProductController::class, 'updateStatus'])
            ->whereNumber('productId')
            ->name('products.status');
        Route::delete('/products/{productId}', [ProductController::class, 'destroy'])
            ->whereNumber('productId')
            ->name('products.destroy');

        // Catalog: Add-on Categories & Add-ons Management
        Route::get('/addon-categories', [AddonCategoryController::class, 'index'])->name('addon-categories.index');
        Route::post('/addon-categories', [AddonCategoryController::class, 'store'])->name('addon-categories.store');
        Route::put('/addon-categories/{categoryId}', [AddonCategoryController::class, 'update'])
            ->whereNumber('categoryId')
            ->name('addon-categories.update');
        Route::delete('/addon-categories/{categoryId}', [AddonCategoryController::class, 'destroy'])
            ->whereNumber('categoryId')
            ->name('addon-categories.destroy');

        Route::get('/addons', [AddOnController::class, 'index'])->name('addons.index');
        Route::post('/addons', [AddOnController::class, 'store'])->name('addons.store');
        Route::get('/addons/{addonId}', [AddOnController::class, 'show'])
            ->whereNumber('addonId')
            ->name('addons.show');
        Route::put('/addons/{addonId}', [AddOnController::class, 'update'])
            ->whereNumber('addonId')
            ->name('addons.update');
        Route::delete('/addons/{addonId}', [AddOnController::class, 'destroy'])
            ->whereNumber('addonId')
            ->name('addons.destroy');

        // Catalog: Combos Management
        Route::get('/combos', [ComboController::class, 'index'])->name('combos.index');
        Route::post('/combos', [ComboController::class, 'store'])->name('combos.store');
        Route::get('/combos/{comboId}', [ComboController::class, 'show'])
            ->whereNumber('comboId')
            ->name('combos.show');
        Route::put('/combos/{comboId}', [ComboController::class, 'update'])
            ->whereNumber('comboId')
            ->name('combos.update');
        Route::patch('/combos/{comboId}/status', [ComboController::class, 'updateStatus'])
            ->whereNumber('comboId')
            ->name('combos.status');
        Route::delete('/combos/{comboId}', [ComboController::class, 'destroy'])
            ->whereNumber('comboId')
            ->name('combos.destroy');
    });

// Authenticated Delivery Staff (Shipper) APIs
Route::prefix('delivery')
    ->name('api.delivery.')
    ->middleware(['auth:sanctum', 'shipper'])
    ->group(function (): void {
        Route::get('/orders/pending', [DeliveryOrderController::class, 'pending'])->name('orders.pending');
        Route::get('/orders/my-orders', [DeliveryOrderController::class, 'myOrders'])->name('orders.my-orders');
        Route::get('/orders/{orderId}', [DeliveryOrderController::class, 'show'])
            ->whereNumber('orderId')
            ->name('orders.show');
        Route::post('/orders/{orderId}/accept', [DeliveryOrderController::class, 'accept'])
            ->whereNumber('orderId')
            ->name('orders.accept');
        Route::patch('/orders/{orderId}/status', [DeliveryOrderController::class, 'updateStatus'])
            ->whereNumber('orderId')
            ->name('orders.status');
    });
