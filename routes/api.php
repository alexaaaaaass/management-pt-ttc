<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Costing\HppCalculatorController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\Marketing\ApprovalFormController;
use App\Http\Controllers\Api\V1\Marketing\OrderConfirmationController;
use App\Http\Controllers\Api\V1\Marketing\SalesOrderController;
use App\Http\Controllers\Api\V1\Master\CategoryItemController;
use App\Http\Controllers\Api\V1\Master\CustomerController;
use App\Http\Controllers\Api\V1\Master\FinishGoodItemController;
use App\Http\Controllers\Api\V1\Master\MasterItemController;
use App\Http\Controllers\Api\V1\Master\SatuanController;
use App\Http\Controllers\Api\V1\Master\SupplierController;
use App\Http\Controllers\Api\V1\Master\TypeItemController;
use App\Http\Controllers\Api\V1\Purchasing\PurchaseOrderController;
use App\Http\Controllers\Api\V1\Purchasing\PurchaseRequestController;
use App\Http\Controllers\Api\V1\System\RoleController;
use App\Http\Controllers\Api\V1\System\UserController;
use App\Http\Controllers\Api\V1\Warehouse\FinishGoodStockController;
use App\Http\Controllers\Api\V1\Warehouse\IssueMaterialController;
use App\Http\Controllers\Api\V1\Warehouse\MaterialStockController;
use App\Http\Controllers\Api\V1\Warehouse\PenerimaanBarangController;
use App\Http\Controllers\Api\V1\Production\SPKController;
use App\Http\Controllers\Api\V1\Production\PracetakController;
use App\Http\Controllers\Api\V1\Production\IMRPrintingController;
use App\Http\Controllers\Api\V1\Production\IMRFinishController;
use App\Http\Controllers\Api\V1\Production\PackagingController;
use App\Http\Controllers\Api\V1\Production\SubcountOutController;
use App\Http\Controllers\Api\V1\Production\SubcountInController;
use App\Http\Controllers\Api\V1\Production\DieMakingController;
use App\Http\Controllers\Api\V1\Production\PrintingController;
use App\Http\Controllers\Api\V1\Production\FinishingController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ApprovalFormPdfController;
use App\Http\Controllers\BeritaAcaraPdfController;
use App\Http\Controllers\ExternalReturnPdfController;
use App\Http\Controllers\IMRPrintingPdfController;
use App\Http\Controllers\OrderConfirmationPdfController;
use App\Http\Controllers\PenerimaanBarangPdfController;
use App\Http\Controllers\PurchaseOrderPdfController;
use App\Http\Controllers\PurchaseRequestPdfController;
use App\Http\Controllers\SalesOrderPdfController;
use App\Http\Controllers\SubcountInPdfController;
use App\Http\Controllers\SubcountOutPdfController;
use App\Http\Controllers\SuratJalanPdfController;

/*
|--------------------------------------------------------------------------
| API Routes (TTC Manufacturing ERP - Decoupled Next.js Backend)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'active.user'])->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('v1')->name('api.v1.')->group(function () {

    // =========================================================================
    // PUBLIC AUTH ROUTES
    // =========================================================================
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');

    // =========================================================================
    // PROTECTED ERP API ROUTES (Sanctum Token / SPA Session)
    // =========================================================================
    Route::middleware(['auth:sanctum', 'active.user'])->group(function () {

        // Auth & RBAC Profile
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        // Dashboard Overview & KPIs
        Route::get('/dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');

        // Costing & Flexo Zonten HPP Calculator
        Route::post('/costing/flexo-hpp/calculate', [HppCalculatorController::class, 'calculate'])
            ->name('costing.flexo-hpp.calculate');

        // Warehouse: Material Stocks, Finish Good Stocks, Penerimaan Barang, Pengeluaran Material
        Route::prefix('warehouse')->name('warehouse.')->group(function () {
            Route::get('/material-stocks', [MaterialStockController::class, 'index'])->name('material-stocks.index');
            Route::get('/material-stocks/{materialStock}/track', [MaterialStockController::class, 'track'])->name('material-stocks.track');
            Route::post('/material-stocks/{materialStock}/adjust', [MaterialStockController::class, 'adjust'])->name('material-stocks.adjust');
            Route::get('/material-movements', [MaterialStockController::class, 'movements'])->name('material-movements.index');

            Route::get('/finish-good-stocks', [FinishGoodStockController::class, 'index'])->name('finish-good-stocks.index');
            Route::get('/finish-good-stocks/{finishGoodStock}/track', [FinishGoodStockController::class, 'track'])->name('finish-good-stocks.track');
            Route::post('/finish-good-stocks/{finishGoodStock}/adjust', [FinishGoodStockController::class, 'adjust'])->name('finish-good-stocks.adjust');
            Route::get('/finish-good-ledgers', [FinishGoodStockController::class, 'ledgers'])->name('finish-good-ledgers.index');

            Route::get('/penerimaan-barangs/options', [PenerimaanBarangController::class, 'options'])->name('penerimaan-barangs.options');
            Route::apiResource('/penerimaan-barangs', PenerimaanBarangController::class)->only(['index', 'store', 'show', 'update', 'destroy']);

            Route::get('/issue-materials', [IssueMaterialController::class, 'index'])->name('issue-materials.index');
            Route::post('/issue-materials/{imrPrinting}/issue', [IssueMaterialController::class, 'issue'])->name('issue-materials.issue');
            Route::post('/issue-materials/{imrPrinting}/cancel', [IssueMaterialController::class, 'cancel'])->name('issue-materials.cancel');
        });

        // Master Data (Fase 2)
        Route::prefix('master')->name('master.')->group(function () {
            Route::apiResource('/customers', CustomerController::class);
            Route::apiResource('/suppliers', SupplierController::class);
            Route::apiResource('/satuans', SatuanController::class);
            Route::apiResource('/categories', CategoryItemController::class);
            Route::apiResource('/types', TypeItemController::class);

            Route::get('/items/options', [MasterItemController::class, 'options'])->name('items.options');
            Route::apiResource('/items', MasterItemController::class)
                ->parameters(['items' => 'masterItem']);

            Route::get('/finish-good-items/options', [FinishGoodItemController::class, 'options'])->name('finish-good-items.options');
            Route::post('/finish-good-items/{id}/restore', [FinishGoodItemController::class, 'restore'])->name('finish-good-items.restore');
            Route::apiResource('/finish-good-items', FinishGoodItemController::class);
        });

        // System & RBAC Management (Fase 2)
        Route::prefix('system')->name('system.')->group(function () {
            Route::apiResource('/users', UserController::class);
            Route::get('/permissions', [RoleController::class, 'permissions'])->name('permissions.index');
            Route::apiResource('/roles', RoleController::class);
        });

        // Marketing End-to-End Workflow (Fase 3)
        Route::prefix('marketing')->name('marketing.')->group(function () {
            Route::get('/approval-forms/options', [ApprovalFormController::class, 'options'])->name('approval-forms.options');
            Route::post('/approval-forms/{approvalForm}/convert-to-oc', [ApprovalFormController::class, 'convertToOc'])->name('approval-forms.convert-to-oc');
            Route::apiResource('/approval-forms', ApprovalFormController::class);

            Route::post('/order-confirmations/{orderConfirmation}/convert-to-so', [OrderConfirmationController::class, 'convertToSo'])->name('order-confirmations.convert-to-so');
            Route::apiResource('/order-confirmations', OrderConfirmationController::class);

            Route::get('/sales-orders/options', [SalesOrderController::class, 'options'])->name('sales-orders.options');
            Route::apiResource('/sales-orders', SalesOrderController::class);
        });

        // Purchasing: Purchase Request & Purchase Order (Fase 4)
        Route::prefix('purchasing')->name('purchasing.')->group(function () {
            Route::get('/purchase-requests/options', [PurchaseRequestController::class, 'options'])->name('purchase-requests.options');
            Route::post('/purchase-requests/{purchaseRequest}/authorize', [PurchaseRequestController::class, 'authorizeToggle'])->name('purchase-requests.authorize');
            Route::apiResource('/purchase-requests', PurchaseRequestController::class)->only(['index', 'store', 'show', 'update', 'destroy']);

            Route::get('/purchase-orders/options', [PurchaseOrderController::class, 'options'])->name('purchase-orders.options');
            Route::apiResource('/purchase-orders', PurchaseOrderController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
        });

        // PPIC / Produksi (Fase 5)
        Route::prefix('production')->name('production.')->group(function () {
            // Master SPK
            Route::apiResource('/spk', SPKController::class);

            // Pracetak (Pre-press)
            Route::apiResource('/pracetak', PracetakController::class);

            // IMR Printing (Printing / Die Making station)
            Route::apiResource('/imr-printings', IMRPrintingController::class);

            // IMR Finish
            Route::apiResource('/imr-finishes', IMRFinishController::class);

            // Packaging
            Route::apiResource('/packagings', PackagingController::class);

            // Subcount Out / In (Maklon / Subcontract)
            Route::apiResource('/subcount-outs', SubcountOutController::class);
            Route::apiResource('/subcount-ins', SubcountInController::class);

            // Die Making
            Route::apiResource('/die-makings', DieMakingController::class);

            // Printing
            Route::apiResource('/printings', PrintingController::class);

            // Finishing
            Route::apiResource('/finishing', FinishingController::class);
        });

        // PDF / Print Endpoints (Next.js client-side print)
        Route::prefix('pdf')->name('pdf.')->group(function () {
            // Marketing
            Route::get('/approval-forms/{approvalForm}/preview', [ApprovalFormPdfController::class, 'preview'])->name('approval-forms.preview');
            Route::get('/approval-forms/{approvalForm}/download', [ApprovalFormPdfController::class, 'download'])->name('approval-forms.download');
            Route::get('/order-confirmations/{orderConfirmation}/preview', [OrderConfirmationPdfController::class, 'preview'])->name('order-confirmations.preview');
            Route::get('/order-confirmations/{orderConfirmation}/download', [OrderConfirmationPdfController::class, 'download'])->name('order-confirmations.download');
            Route::get('/sales-orders/{salesOrder}/preview', [SalesOrderPdfController::class, 'preview'])->name('sales-orders.preview');
            Route::get('/sales-orders/{salesOrder}/download', [SalesOrderPdfController::class, 'download'])->name('sales-orders.download');

            // Purchasing
            Route::get('/purchase-requests/{purchaseRequest}/preview', [PurchaseRequestPdfController::class, 'preview'])->name('purchase-requests.preview');
            Route::get('/purchase-requests/{purchaseRequest}/download', [PurchaseRequestPdfController::class, 'download'])->name('purchase-requests.download');
            Route::get('/purchase-orders/{purchaseOrder}/preview', [PurchaseOrderPdfController::class, 'preview'])->name('purchase-orders.preview');
            Route::get('/purchase-orders/{purchaseOrder}/download', [PurchaseOrderPdfController::class, 'download'])->name('purchase-orders.download');

            // Warehouse
            Route::get('/penerimaan-barangs/{penerimaanBarang}/preview', [PenerimaanBarangPdfController::class, 'preview'])->name('penerimaan-barangs.preview');
            Route::get('/penerimaan-barangs/{penerimaanBarang}/download', [PenerimaanBarangPdfController::class, 'download'])->name('penerimaan-barangs.download');

            // Dispatch
            Route::get('/surat-jalans/{suratJalan}/preview', [SuratJalanPdfController::class, 'preview'])->name('surat-jalans.preview');
            Route::get('/surat-jalans/{suratJalan}/download', [SuratJalanPdfController::class, 'download'])->name('surat-jalans.download');
            Route::get('/berita-acaras/{beritaAcara}/preview', [BeritaAcaraPdfController::class, 'preview'])->name('berita-acaras.preview');

            // Production / PPIC
            Route::get('/subcount-ins/{subcountIn}/preview', [SubcountInPdfController::class, 'preview'])->name('subcount-ins.preview');
            Route::get('/subcount-ins/{subcountIn}/download', [SubcountInPdfController::class, 'download'])->name('subcount-ins.download');
            Route::get('/subcount-outs/{subcountOut}/preview', [SubcountOutPdfController::class, 'preview'])->name('subcount-outs.preview');
            Route::get('/subcount-outs/{subcountOut}/download', [SubcountOutPdfController::class, 'download'])->name('subcount-outs.download');
            Route::get('/imr-printings/{imr}/preview', [IMRPrintingPdfController::class, 'preview'])->name('imr-printings.preview');
            Route::get('/external-returns/{externalReturn}/preview', [ExternalReturnPdfController::class, 'preview'])->name('external-returns.preview');
            Route::get('/external-returns/{externalReturn}/download', [ExternalReturnPdfController::class, 'download'])->name('external-returns.download');
        });
    });
});
