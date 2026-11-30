<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Customer\CartController;
use App\Http\Controllers\Api\Customer\CatalogController;
use App\Http\Controllers\Api\Customer\OrderController;
use App\Http\Controllers\Api\Customer\ProfileController;
use App\Http\Controllers\Api\Customer\ShippingInfoController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->name('api.login');
Route::post('/register', [AuthController::class, 'register'])->name('api.register');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');
    Route::get('/user', function (Request $request): JsonResponse {
        $account = $request->user()->load('role:role_id,role_name');

        return response()->json([
            'account_id' => $account->account_id,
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
    });
});
