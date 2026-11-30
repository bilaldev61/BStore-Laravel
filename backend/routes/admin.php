<?php

/**
 * Server-rendered admin panel.
 *
 * Required from routes/web.php so every route inherits the `web` middleware group
 * (session cookie, CSRF token, cookies). The panel cannot live under `api.php`:
 * the JSON guard there answers 401 with a body a browser would render as raw text,
 * and Blade forms have no way to attach a bearer token.
 *
 * Route names are the ones the sidebar in layouts/admin.blade.php links to.
 */

use App\Http\Controllers\Admin\Web\AdminWebAccountController;
use App\Http\Controllers\Admin\Web\AdminWebAuthController;
use App\Http\Controllers\Admin\Web\AdminWebBrandController;
use App\Http\Controllers\Admin\Web\AdminWebCategoryController;
use App\Http\Controllers\Admin\Web\AdminWebContactMessageController;
use App\Http\Controllers\Admin\Web\AdminWebCustomerController;
use App\Http\Controllers\Admin\Web\AdminWebDashboardController;
use App\Http\Controllers\Admin\Web\AdminWebDeliveryController;
use App\Http\Controllers\Admin\Web\AdminWebInventoryController;
use App\Http\Controllers\Admin\Web\AdminWebNotificationController;
use App\Http\Controllers\Admin\Web\AdminWebOrderController;
use App\Http\Controllers\Admin\Web\AdminWebProductController;
use App\Http\Controllers\Admin\Web\AdminWebReturnController;
use App\Http\Controllers\Admin\Web\AdminWebReviewController;
use App\Http\Controllers\Admin\Web\AdminWebSettingController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/sign-in', [AdminWebAuthController::class, 'showLogin'])->name('login');
    Route::post('/sign-in', [AdminWebAuthController::class, 'login'])->name('login.post');

    Route::middleware('admin.web')->group(function () {
        // Staff have no dashboard, so the panel root lands on the section each
        // tier is allowed to open.
        Route::get('/', function () {
            /** @var \App\Models\User|null $user */
            $user = Auth::user();

            return redirect()->route($user->isAdmin() ? 'admin.dashboard' : 'admin.products');
        });

        // Operations staff reach these three areas: catalogue, stock and orders.
        // Everything below them is super-admin only.

        // Products: moderation, visibility, catalogue metadata, create and edit.
        Route::get('/products', [AdminWebProductController::class, 'index'])->name('products');
        Route::get('/products/create', [AdminWebProductController::class, 'create'])->name('products.create');
        Route::post('/products', [AdminWebProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}/edit', [AdminWebProductController::class, 'edit'])->name('products.edit');
        Route::patch('/products/{product}', [AdminWebProductController::class, 'update'])->name('products.update');
        Route::post('/products/{product}/media', [AdminWebProductController::class, 'updateMedia'])->name('products.media');
        Route::patch('/products/{product}/status', [AdminWebProductController::class, 'updateStatus'])->name('products.status');
        Route::patch('/products/{product}/visibility', [AdminWebProductController::class, 'toggleVisibility'])->name('products.visibility');
        Route::delete('/products/{product}', [AdminWebProductController::class, 'destroy'])->name('products.destroy');

        // Inventory: live stock, price and availability per variant of the store.
        Route::get('/inventory', [AdminWebInventoryController::class, 'index'])->name('inventory');
        Route::patch('/inventory/{inventory}', [AdminWebInventoryController::class, 'update'])->name('inventory.update');

        // Orders: pipeline for the whole order and per store.
        Route::get('/orders', [AdminWebOrderController::class, 'index'])->name('orders');
        Route::get('/orders/{order}', [AdminWebOrderController::class, 'show'])->name('orders.show');
        Route::patch('/orders/{order}/status', [AdminWebOrderController::class, 'updateStatus'])->name('orders.status');
        Route::patch('/sub-orders/{subOrder}/status', [AdminWebOrderController::class, 'updateSubOrderStatus'])->name('sub-orders.status');

        // Buyer cancellation requests: staff approve (cancel + queue refund) or reject.
        Route::patch('/orders/{order}/cancellation/approve', [AdminWebOrderController::class, 'approveCancellation'])->name('orders.cancellation.approve');
        Route::patch('/orders/{order}/cancellation/reject', [AdminWebOrderController::class, 'rejectCancellation'])->name('orders.cancellation.reject');

        // Bell feed: both tiers poll it, and the payload drops anything the role
        // cannot open (see AdminNotificationService::summary()).
        Route::get('/notifications', [AdminWebNotificationController::class, 'index'])->name('notifications');
        Route::post('/notifications/seen', [AdminWebNotificationController::class, 'seen'])->name('notifications.seen');

        Route::middleware('admin.super')->group(function () {
            // Dashboard: figures plus the hourly / daily / monthly revenue series.
            Route::get('/dashboard', [AdminWebDashboardController::class, 'index'])->name('dashboard');
            Route::get('/dashboard/analytics', [AdminWebDashboardController::class, 'analytics'])->name('dashboard.analytics');

            // Customers: buyers of the marketplace. Panel staff and administrators are
            // managed on the Team & access screen instead, not here.
            Route::get('/customers', [AdminWebCustomerController::class, 'index'])->name('customers');
            Route::patch('/customers/{user}', [AdminWebCustomerController::class, 'update'])->name('customers.update');
            Route::delete('/customers/{user}', [AdminWebCustomerController::class, 'destroy'])->name('customers.destroy');

            // Categories.
            Route::get('/settings/categories', [AdminWebCategoryController::class, 'index'])->name('categories');
            Route::post('/categories', [AdminWebCategoryController::class, 'store'])->name('categories.store');
            Route::patch('/categories/{category}', [AdminWebCategoryController::class, 'update'])->name('categories.update');
            Route::patch('/categories/{category}/active', [AdminWebCategoryController::class, 'toggleActive'])->name('categories.active');
            Route::delete('/categories/{category}', [AdminWebCategoryController::class, 'destroy'])->name('categories.destroy');

            // Brands.
            Route::get('/settings/brands', [AdminWebBrandController::class, 'index'])->name('brands');
            Route::post('/brands', [AdminWebBrandController::class, 'store'])->name('brands.store');
            Route::patch('/brands/{brand}', [AdminWebBrandController::class, 'update'])->name('brands.update');
            Route::patch('/brands/{brand}/active', [AdminWebBrandController::class, 'toggleActive'])->name('brands.active');
            Route::delete('/brands/{brand}', [AdminWebBrandController::class, 'destroy'])->name('brands.destroy');

            // Reviews: moderation and the reply thread.
            Route::get('/reviews', [AdminWebReviewController::class, 'index'])->name('reviews');
            Route::patch('/reviews/{review}', [AdminWebReviewController::class, 'reply'])->name('reviews.reply');
            Route::patch('/reviews/{review}/approve', [AdminWebReviewController::class, 'approve'])->name('reviews.approve');
            Route::delete('/reviews/{review}', [AdminWebReviewController::class, 'destroy'])->name('reviews.destroy');

            // Contact messages: enquiries from the storefront contact form, with replies.
            Route::get('/contact-messages', [AdminWebContactMessageController::class, 'index'])->name('contact-messages');
            Route::patch('/contact-messages/{contactMessage}', [AdminWebContactMessageController::class, 'reply'])->name('contact-messages.reply');
            Route::patch('/contact-messages/{contactMessage}/status', [AdminWebContactMessageController::class, 'updateStatus'])->name('contact-messages.status');
            Route::delete('/contact-messages/{contactMessage}', [AdminWebContactMessageController::class, 'destroy'])->name('contact-messages.destroy');

            // Returns: refunds raised from paid sub-orders, then processed or rejected.
            Route::get('/returns', [AdminWebReturnController::class, 'index'])->name('returns');
            Route::post('/returns', [AdminWebReturnController::class, 'store'])->name('returns.store');
            Route::patch('/returns/{refund}', [AdminWebReturnController::class, 'process'])->name('returns.process');

            // Delivery: couriers and tracking codes on sub-order shipments.
            Route::get('/delivery-partners', [AdminWebDeliveryController::class, 'index'])->name('delivery');
            Route::post('/shipments', [AdminWebDeliveryController::class, 'store'])->name('shipments.store');
            Route::patch('/shipments/{shipment}', [AdminWebDeliveryController::class, 'update'])->name('shipments.update');
            Route::delete('/shipments/{shipment}', [AdminWebDeliveryController::class, 'destroy'])->name('shipments.destroy');

            // Currency settings behind currency_symbol().
            Route::get('/settings/currency', [AdminWebSettingController::class, 'currency'])->name('currency');
            Route::patch('/settings/currency', [AdminWebSettingController::class, 'saveCurrency'])->name('currency.save');

            // Order auto-delete settings and the manual run.
            Route::get('/settings/auto-delete', [AdminWebSettingController::class, 'autoDelete'])->name('settings.auto-delete');
            Route::patch('/settings/auto-delete', [AdminWebSettingController::class, 'saveAutoDelete'])->name('settings.auto-delete.save');
            Route::post('/settings/auto-delete/run', [AdminWebSettingController::class, 'runAutoDelete'])->name('settings.auto-delete.run');

            // Who may sign in to the panel (administrators and operations staff).
            Route::get('/settings/admin-accounts', [AdminWebAccountController::class, 'index'])->name('accounts');
            Route::post('/admin-accounts', [AdminWebAccountController::class, 'store'])->name('accounts.store');
            Route::patch('/admin-accounts/{user}', [AdminWebAccountController::class, 'toggle'])->name('accounts.toggle');
            Route::patch('/admin-accounts/{user}/role', [AdminWebAccountController::class, 'updateRole'])->name('accounts.role');
            Route::delete('/admin-accounts/{user}', [AdminWebAccountController::class, 'destroy'])->name('accounts.destroy');
        });
    });
});

// The layout posts its sign-out form to `route('logout')`, so the name lives
// at the top level rather than under the `admin.` prefix.
Route::post('logout', [AdminWebAuthController::class, 'logout'])->name('logout');
