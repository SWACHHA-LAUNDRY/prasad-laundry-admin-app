<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\Admin\AdminApiController;
use App\Http\Controllers\Api\Admin\ServerHealthController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\MediaController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\RiderController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', HealthController::class);
    Route::get('/settings/public', [CatalogController::class, 'settings']);
    Route::get('/brand/favicon', [CatalogController::class, 'favicon']);
    Route::get('/services', [CatalogController::class, 'services']);
    Route::get('/services/website', [CatalogController::class, 'websiteServices']);
    Route::get('/items', [CatalogController::class, 'items']);
    Route::get('/rates', [CatalogController::class, 'rates']);

    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:auth');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:auth');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth');
    Route::post('/payments/razorpay/webhook', [PaymentController::class, 'webhook']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::patch('/auth/profile', [AuthController::class, 'updateProfile']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/verify-phone', [AuthController::class, 'verifyPhone']);

        Route::post('/media/upload', [MediaController::class, 'upload'])->middleware('throttle:uploads');

        Route::get('/addresses', [AddressController::class, 'index']);
        Route::post('/addresses', [AddressController::class, 'store']);
        Route::post('/addresses/locate', [AddressController::class, 'locate']);
        Route::patch('/addresses/{address}', [AddressController::class, 'update']);

        Route::get('/orders', [OrderController::class, 'index']);
        Route::post('/orders', [OrderController::class, 'store']);
        Route::post('/coupons/quote', [OrderController::class, 'quoteCoupon']);
        Route::get('/coupons/auto', [OrderController::class, 'autoCoupon']);
        Route::get('/orders/{order}', [OrderController::class, 'show']);
        Route::get('/orders/{order}/invoice', [InvoiceController::class, 'show']);
        Route::get('/orders/{order}/invoice/pdf', [InvoiceController::class, 'pdf']);
        Route::post('/orders/{order}/status', [OrderController::class, 'updateStatus']);
        Route::get('/account/ledger', [InvoiceController::class, 'myLedger']);
        Route::get('/account/ledger/pdf', [InvoiceController::class, 'myLedgerPdf']);
        Route::get('/account/invoices', [InvoiceController::class, 'myInvoices']);

        Route::post('/payments/razorpay/order', [PaymentController::class, 'createRazorpayOrder']);
        Route::post('/payments/confirm', [PaymentController::class, 'confirm']);
        Route::post('/payments/upi-qr', [PaymentController::class, 'upiQr']);

        Route::get('/rider/run-sheet', [RiderController::class, 'runSheet']);
        Route::post('/rider/shift/start', [RiderController::class, 'startShift']);
        Route::post('/rider/shift/end', [RiderController::class, 'endShift']);
        Route::post('/rider/orders/{order}/pin', [RiderController::class, 'pinOrderLocation']);
        Route::get('/rider/available-pickups', [RiderController::class, 'availablePickups']);
        Route::post('/rider/orders/{order}/claim', [RiderController::class, 'claimPickup']);
        Route::post('/rider/orders/{order}/pickup', [RiderController::class, 'confirmPickup']);
        Route::post('/rider/orders/{order}/handover', [RiderController::class, 'handoverToLaundry']);
        Route::post('/rider/orders/{order}/collect-laundry', [RiderController::class, 'collectFromLaundry']);
        Route::post('/rider/orders/{order}/collect', [RiderController::class, 'collectPayment']);
        Route::post('/rider/settlements', [RiderController::class, 'settleCash'])->middleware('role:super_admin,floor_operator');

        Route::post('/devices/register', [DeviceController::class, 'registerToken']);
        Route::post('/devices/unregister', [DeviceController::class, 'unregisterToken']);
        Route::post('/rider/location', [DeviceController::class, 'pingLocation']);

        Route::prefix('admin')->middleware('admin')->group(function () {
            $admin = AdminApiController::class;
            Route::get('/dashboard', [$admin, 'dashboard']);
            Route::get('/rider-locations', [DeviceController::class, 'latestLocations']);
            Route::get('/units', [$admin, 'units']);
            Route::post('/units', [$admin, 'storeUnit']);
            Route::patch('/units/{unit}', [$admin, 'updateUnit']);
            Route::delete('/units/{unit}', [$admin, 'destroyUnit']);
            Route::get('/items', [$admin, 'items']);
            Route::post('/items', [$admin, 'storeItem']);
            Route::patch('/items/{item}', [$admin, 'updateItem']);
            Route::delete('/items/{item}', [$admin, 'destroyItem']);
            Route::get('/services', [$admin, 'services']);
            Route::post('/services', [$admin, 'storeService']);
            Route::patch('/services/{service}', [$admin, 'updateService']);
            Route::delete('/services/{service}', [$admin, 'destroyService']);
            Route::get('/rates', [$admin, 'rates']);
            Route::post('/rates', [$admin, 'storeRate']);
            Route::get('/discounts', [$admin, 'discounts']);
            Route::post('/discounts', [$admin, 'storeDiscount']);
            Route::patch('/discounts/{client}', [$admin, 'updateDiscount']);
            Route::get('/coupons', [$admin, 'coupons']);
            Route::post('/coupons', [$admin, 'storeCoupon']);
            Route::patch('/coupons/{coupon}', [$admin, 'updateCoupon']);
            Route::get('/clients', [$admin, 'clients']);
            Route::post('/clients', [$admin, 'storeClient']);
            Route::patch('/clients/{client}', [$admin, 'updateClient']);
            Route::get('/clients/{client}/history', [$admin, 'clientHistory']);
            Route::patch('/clients/{client}/addresses/{address}', [$admin, 'updateClientAddress']);
            Route::get('/users', [$admin, 'users']);
            Route::post('/users', [$admin, 'storeUser']);
            Route::patch('/users/{user}', [$admin, 'updateUser']);
            Route::patch('/users/{user}/email', [$admin, 'updateUserEmail']);
            Route::get('/orders', [$admin, 'orders']);
            Route::post('/orders/phone-pickup/locate', [$admin, 'locatePhonePickup']);
            Route::post('/orders/phone-pickup', [$admin, 'storePhonePickup']);
            Route::get('/rider-shifts', [$admin, 'riderShifts']);
            Route::patch('/orders/{order}', [$admin, 'updateOrder']);
            Route::get('/plant', [$admin, 'plant']);
            Route::post('/plant/{order}/move', [$admin, 'movePlant']);
            Route::get('/orders/{order}/sticker', [$admin, 'sticker']);
            Route::post('/orders/{order}/sticker/printed', [$admin, 'markStickerPrinted']);
            Route::post('/orders/{order}/confirm-pieces', [$admin, 'confirmPieces']);
            Route::get('/stickers', [$admin, 'stickers']);
            Route::get('/stickers/bulk', [$admin, 'bulkStickers']);
            Route::post('/stickers/bulk/printed', [$admin, 'markBulkStickersPrinted']);
            Route::post('/batches', [$admin, 'storeBatch']);
            Route::post('/batches/{batch}/move', [$admin, 'moveBatch']);
            Route::get('/employees', [$admin, 'employees']);
            Route::post('/employees', [$admin, 'storeEmployee']);
            Route::patch('/employees/{employee}', [$admin, 'updateEmployee']);
            Route::delete('/employees/{employee}', [$admin, 'destroyEmployee']);
            Route::get('/labour/sheet', [$admin, 'labourSheet']);
            Route::post('/labour/attendance', [$admin, 'saveAttendance']);
            Route::post('/labour/advance', [$admin, 'saveAdvance']);
            Route::post('/labour/nominate', [$admin, 'nominatePay']);
            Route::get('/employees/{employee}/khata', [$admin, 'employeeKhata']);
            Route::get('/employees/{employee}/paid-history/pdf', [$admin, 'employeePaidHistoryPdf']);
            Route::post('/employees/{employee}/pay', [$admin, 'payWage']);
            Route::get('/reports', [\App\Http\Controllers\Api\Admin\AdminReportController::class, 'index']);
            Route::get('/reports/{report}', [\App\Http\Controllers\Api\Admin\AdminReportController::class, 'show']);
            Route::get('/reports/{report}/excel', [\App\Http\Controllers\Api\Admin\AdminReportController::class, 'excel']);
            Route::get('/books', [$admin, 'books']);
            Route::post('/books', [$admin, 'storeVoucher']);
            Route::get('/profit-loss', [$admin, 'profitLoss']);
            Route::get('/accounts', [$admin, 'accounts']);
            Route::get('/ledger/report', [InvoiceController::class, 'adminReport']);
            Route::get('/ledger/report/pdf', [InvoiceController::class, 'adminReportPdf']);
            Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'adminPdf']);
            Route::get('/settlements', [$admin, 'settlements']);
            Route::post('/settlements', [$admin, 'storeSettlement']);
            Route::get('/settings', [$admin, 'settings']);
            Route::put('/settings', [$admin, 'updateSettings']);
            Route::get('/menus', [$admin, 'menus']);
            Route::post('/menus', [$admin, 'storeMenu']);
            Route::put('/menus/{menu}', [$admin, 'updateMenu']);
            Route::delete('/menus/{menu}', [$admin, 'destroyMenu']);
            Route::post('/menus/sync-role', [$admin, 'syncMenuRole']);
            Route::get('/server-health', [ServerHealthController::class, 'show']);
            Route::post('/server-health/migrate', [ServerHealthController::class, 'migrate'])
                ->middleware('throttle:3,1');
        });
    });
});
