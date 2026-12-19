<?php

use App\Http\Controllers\Accounts\LedgerController;
use App\Http\Controllers\Accounts\TrialBalanceController;
use App\Http\Controllers\Accounts\VoucherController;
use App\Http\Controllers\Admin\DesignationController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\SubAdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Hr\AttendanceController;
use App\Http\Controllers\Hr\EmployeeController;
use App\Http\Controllers\Hr\PayrollController;
use App\Http\Controllers\Hr\PayslipController;
use App\Http\Controllers\Hr\ShiftController;
use App\Http\Controllers\Masters\MachineController;
use App\Http\Controllers\Masters\MouldController;
use App\Http\Controllers\Masters\NeckController;
use App\Http\Controllers\Masters\ProductController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\Orders\ApprovalController;
use App\Http\Controllers\Orders\CustomerController;
use App\Http\Controllers\Orders\SalesOrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Sales\FollowUpController;
use App\Http\Controllers\Sales\LeadController;
use App\Http\Controllers\Sales\QualificationController;
use App\Http\Controllers\Sales\QuotationController;
use App\Http\Controllers\Sales\RetentionController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

// WhatsApp webhook from Meta (public; CSRF-exempt in bootstrap/app.php). The POST is signed with the app secret.
Route::get('webhooks/whatsapp', [\App\Http\Controllers\Webhooks\WhatsAppWebhookController::class, 'verify'])->name('whatsapp.webhook');
Route::post('webhooks/whatsapp', [\App\Http\Controllers\Webhooks\WhatsAppWebhookController::class, 'receive'])->middleware('throttle:600,1');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');

    // Forgot password: a code by email, then a new password.
    Route::controller(\App\Http\Controllers\PasswordResetController::class)->group(function () {
        Route::get('forgot-password', 'request')->name('password.request');
        Route::post('forgot-password', 'send')->middleware('throttle:10,1')->name('password.email');
        Route::get('reset-password', 'form')->name('password.reset');
        Route::post('reset-password', 'reset')->middleware('throttle:10,1')->name('password.update');
    });
});

// Employee attendance app (Hindi): mobile number + 4-digit PIN, separate from ERP user logins.
Route::prefix('staff')->name('staff.')->group(function () {
    Route::get('login', [\App\Http\Controllers\Staff\StaffController::class, 'showLogin'])->name('login');
    Route::post('login', [\App\Http\Controllers\Staff\StaffController::class, 'login'])->middleware('throttle:20,1')->name('login.attempt');
    Route::middleware('staff')->group(function () {
        Route::get('/', [\App\Http\Controllers\Staff\StaffController::class, 'home'])->name('home');
        Route::post('logout', [\App\Http\Controllers\Staff\StaffController::class, 'logout'])->name('logout');
        Route::get('result', [\App\Http\Controllers\Staff\StaffController::class, 'result'])->name('result');
    });
});
// The link inside the gate QR code: scanning it with the phone camera marks attendance.
Route::get('attendance/scan/{token}', [\App\Http\Controllers\Staff\StaffController::class, 'scan'])->middleware(['staff', 'throttle:30,1'])->name('staff.scan');

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Gate: upload a bill photo (the only thing a gateman's login can do), and view an uploaded photo.
    Route::get('/upload-bill', [\App\Http\Controllers\BillUploadController::class, 'create'])->middleware('module:bill_upload,create')->name('bill-upload.create');
    Route::post('/upload-bill', [\App\Http\Controllers\BillUploadController::class, 'store'])->middleware(['module:bill_upload,create', 'throttle:30,1'])->name('bill-upload.store');
    Route::get('/bill-uploads/{upload}/photo', [\App\Http\Controllers\BillUploadController::class, 'photo'])->name('bill-upload.photo');

    // Inventory — stock items, stock in / out, bulk stock count, and sending low stock to Purchase.
    Route::prefix('inventory')->name('inventory.')->controller(\App\Http\Controllers\Inventory\StockItemController::class)->group(function () {
        Route::get('items', 'index')->middleware('module:inventory,show')->name('items.index');
        Route::get('items/create', 'create')->middleware('module:inventory,create')->name('items.create');
        Route::post('items', 'store')->middleware('module:inventory,create')->name('items.store');
        Route::get('items/bulk', 'bulkForm')->middleware('module:inventory,edit')->name('items.bulk');
        Route::post('items/bulk', 'bulkUpdate')->middleware('module:inventory,edit')->name('items.bulk.update');
        Route::post('items/send-to-purchase', 'sendToPurchase')->middleware('module:inventory,create')->name('items.send-to-purchase');
        Route::get('items/{item}', 'show')->middleware('module:inventory,view')->name('items.show');
        Route::get('items/{item}/edit', 'edit')->middleware('module:inventory,edit')->name('items.edit');
        Route::put('items/{item}', 'update')->middleware('module:inventory,edit')->name('items.update');
        Route::delete('items/{item}', 'destroy')->middleware('module:inventory,delete')->name('items.destroy');
        Route::get('items/{item}/move', 'moveForm')->middleware('module:inventory,create')->name('items.move');
        Route::post('items/{item}/move', 'move')->middleware('module:inventory,create')->name('items.move.store');
    });

    // Purchase — requests raised by low stock, sales orders or by hand; ordered and received into stock.
    Route::prefix('purchase')->name('purchase.')->controller(\App\Http\Controllers\Purchase\PurchaseRequestController::class)->group(function () {
        Route::get('requests', 'index')->middleware('module:purchase,show')->name('requests.index');
        Route::get('requests/create', 'create')->middleware('module:purchase,create')->name('requests.create');
        Route::post('requests', 'store')->middleware('module:purchase,create')->name('requests.store');
        Route::post('requests/order', 'order')->middleware('module:purchase,edit')->name('requests.order');
        Route::post('requests/{purchaseRequest}/receive', 'receive')->middleware('module:purchase,edit')->name('requests.receive');
        Route::post('requests/{purchaseRequest}/cancel', 'cancel')->middleware('module:purchase,edit')->name('requests.cancel');
    });

    // Production — shift / date-wise production, the queue of approved orders, and machines on the floor.
    Route::prefix('production')->name('production.')->controller(\App\Http\Controllers\Production\ProductionController::class)->group(function () {
        Route::get('/', 'index')->middleware('module:production,show')->name('index');
        Route::post('sheet', 'saveSheet')->middleware('module:production,create')->name('sheet.save');
        Route::post('machines/{machine}/state', 'machineState')->middleware('module:production,create')->name('machines.state');
        Route::post('running', 'running')->middleware('module:production,edit')->name('running');
        Route::post('shift-machines', 'addToShift')->middleware('module:production,edit')->name('shift-machines.add');
        Route::delete('shift-machines/{machine}', 'removeFromShift')->middleware('module:production,edit')->name('shift-machines.remove');
        Route::get('queue', 'queue')->middleware('module:production,show')->name('queue');
        Route::post('queue/{job}/complete', 'complete')->middleware('module:production,edit')->name('queue.complete');
        Route::get('machines', 'machines')->middleware('module:production,show')->name('machines');
        Route::post('machines', 'addMachine')->middleware('module:production,edit')->name('machines.add');
        Route::patch('machines/{machine}', 'updateMachine')->middleware('module:production,edit')->name('machines.update');
        Route::delete('machines/{machine}', 'removeMachine')->middleware('module:production,edit')->name('machines.remove');
    });

    // Quality Check — approve / semi-reject (reusable) / reject produced pieces; approved pieces go on to packaging.
    Route::get('/quality', [\App\Http\Controllers\Production\QualityController::class, 'index'])->middleware('module:quality,show')->name('quality.index');
    Route::post('/quality/{entry}', [\App\Http\Controllers\Production\QualityController::class, 'store'])->middleware('module:quality,create')->name('quality.store');

    // POS — direct bills at the counter: a Sale Bill in Accounts, stock out, and money received when paid.
    // WhatsApp Chat: read and reply to WhatsApp messages from the panel.
    Route::prefix('whatsapp')->name('whatsapp.')->controller(\App\Http\Controllers\WhatsApp\ChatController::class)->group(function () {
        Route::get('/', 'index')->middleware('module:whatsapp_chat,show')->name('index');
        Route::get('poll', 'poll')->middleware('module:whatsapp_chat,show')->name('poll');
        Route::get('media/{message}', 'media')->middleware('module:whatsapp_chat,view')->name('media');
        Route::match(['get', 'post'], 'start', 'start')->middleware('module:whatsapp_chat,create')->name('start');
        Route::post('{contact}/send', 'send')->middleware(['module:whatsapp_chat,create', 'throttle:60,1'])->name('send');
        Route::post('{contact}/template', 'template')->middleware(['module:whatsapp_chat,create', 'throttle:30,1'])->name('template');
        Route::patch('{contact}', 'rename')->middleware('module:whatsapp_chat,edit')->name('rename');
    });

    Route::prefix('pos')->name('pos.')->controller(\App\Http\Controllers\Sales\PosController::class)->group(function () {
        Route::get('/', 'index')->middleware('module:pos,show')->name('index');
        Route::post('/', 'store')->middleware('module:pos,create')->name('store');
        Route::get('customers', 'customers')->middleware('module:pos,create')->name('customers');
        Route::get('customers/{customer}/rates', 'rates')->middleware('module:pos,create')->name('rates');
        Route::get('bills', 'bills')->middleware('module:pos,show')->name('bills');
        Route::get('bills/{voucher}', 'show')->middleware('module:pos,view')->name('show');
        Route::delete('bills/{voucher}', 'destroy')->middleware('module:pos,delete')->name('destroy');
        Route::post('bills/{voucher}/dispatch', 'saveDispatch')->middleware('module:pos,create')->name('dispatch');
    });

    // Gate pass: printed with a POS bill; the gate scans it, checks the goods and records the exit.
    Route::prefix('gate-pass')->name('gate-pass.')->controller(\App\Http\Controllers\GatePassController::class)->group(function () {
        Route::get('/', 'index')->middleware('module:gate_pass,show')->name('index');
        Route::get('{dispatch}/print', 'print')->name('print'); // POS or gate access, checked in the controller
        Route::get('{dispatch}', 'show')->middleware('module:gate_pass,show')->name('show');
        Route::post('{dispatch}/exit', 'exit')->middleware(['module:gate_pass,edit', 'throttle:60,1'])->name('exit');
    });

    // Packaging — pack QC-approved pieces (packing material from Inventory), note where they are stored; then finished stock.
    Route::prefix('packaging')->name('packaging.')->controller(\App\Http\Controllers\Production\PackagingController::class)->group(function () {
        Route::get('/', 'index')->middleware('module:packaging,show')->name('index');
        Route::post('/', 'store')->middleware('module:packaging,create')->name('store');
        Route::delete('{packing}', 'destroy')->middleware('module:packaging,delete')->name('destroy');
    });

    // A collecting employee's own payments to collect; each one is open only to the employee it's assigned to.
    Route::get('/my-collections', [\App\Http\Controllers\MyCollectionController::class, 'index'])->name('my-collections.index');
    Route::get('/my-collections/{collection}', [\App\Http\Controllers\MyCollectionController::class, 'show'])->name('my-collections.show');
    Route::post('/my-collections/{collection}/verify', [\App\Http\Controllers\MyCollectionController::class, 'verify'])->middleware('throttle:20,1')->name('my-collections.verify');
    Route::post('/my-collections/{collection}/receive', [\App\Http\Controllers\MyCollectionController::class, 'receive'])->name('my-collections.receive');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');

    // ERP modules — each one checks the user's "show" right.
    // Row status dropdowns and bulk status / delete on list pages; rights are checked per list.
    Route::post('list-actions/{list}/bulk', [\App\Http\Controllers\ListActionController::class, 'bulk'])->name('list-actions.bulk');
    Route::patch('list-actions/{list}/{id}/status', [\App\Http\Controllers\ListActionController::class, 'status'])->whereNumber('id')->name('list-actions.status');

    Route::get('/modules/{module}', [ModuleController::class, 'show'])->name('modules.show');

    // Masters — every action is gated by the matching right on its module.
    Route::prefix('masters')->name('masters.')->group(function () {
        // Before the resource routes, so "owner-search" isn't read as a mould.
        Route::get('moulds/owner-search', [MouldController::class, 'ownerSearch'])->middleware('module:mould_master,show')->name('moulds.owner-search');
        Route::post('moulds/{mould}/plate', [MouldController::class, 'changePlate'])->middleware('module:mould_master,edit')->name('moulds.plate');

        foreach ([
            'necks' => [NeckController::class, 'neck_master', 'neck'],
            'moulds' => [MouldController::class, 'mould_master', 'mould'],
            'products' => [ProductController::class, 'product_master', 'product'],
            'machines' => [MachineController::class, 'machine_master', 'machine'],
        ] as $uri => [$controller, $module, $param]) {
            Route::get($uri, [$controller, 'index'])->middleware("module:$module,show")->name("$uri.index");
            Route::get("$uri/create", [$controller, 'create'])->middleware("module:$module,create")->name("$uri.create");
            Route::post($uri, [$controller, 'store'])->middleware("module:$module,create")->name("$uri.store");
            Route::get("$uri/{{$param}}", [$controller, 'show'])->middleware("module:$module,view")->name("$uri.show");
            Route::get("$uri/{{$param}}/edit", [$controller, 'edit'])->middleware("module:$module,edit")->name("$uri.edit");
            Route::put("$uri/{{$param}}", [$controller, 'update'])->middleware("module:$module,edit")->name("$uri.update");
            Route::delete("$uri/{{$param}}", [$controller, 'destroy'])->middleware("module:$module,delete")->name("$uri.destroy");
        }
    });

    // Sales & CRM — each screen is gated by the matching right on its module.
    Route::prefix('sales')->name('sales.')->group(function () {
        // Before the resource routes, so these aren't read as a lead.
        Route::get('leads/buyer-search', [LeadController::class, 'buyerSearch'])->middleware('module:sales_leads,show')->name('leads.buyer-search');
        Route::get('leads/product-search', [LeadController::class, 'productSearch'])->middleware('module:sales_leads,show')->name('leads.product-search');

        // Lead Finder: businesses from Google Maps (at most 200 new a day), then added to Leads.
        Route::prefix('lead-finder')->name('lead-finder.')->controller(\App\Http\Controllers\Sales\LeadFinderController::class)->group(function () {
            Route::get('/', 'index')->middleware('module:lead_finder,show')->name('index');
            Route::post('/', 'store')->middleware('module:lead_finder,create')->name('store');
            Route::post('found', 'bulk')->middleware('module:lead_finder,edit')->name('bulk');
            Route::get('searches/{search}', 'show')->middleware('module:lead_finder,view')->name('show');
            Route::post('searches/{search}/step', 'step')->middleware('module:lead_finder,create')->name('step');
            Route::post('searches/{search}/stop', 'stop')->middleware('module:lead_finder,create')->name('stop');
            Route::post('searches/{search}/resume', 'resume')->middleware('module:lead_finder,create')->name('resume');
        });

        foreach ([
            'leads' => [LeadController::class, 'sales_leads', 'lead'],
            'quotations' => [QuotationController::class, 'sales_quotations', 'quotation'],
            'followups' => [FollowUpController::class, 'sales_followups', 'followUp'],
            'retention' => [RetentionController::class, 'sales_retention', 'customer'],
        ] as $uri => [$controller, $module, $param]) {
            Route::get($uri, [$controller, 'index'])->middleware("module:$module,show")->name("$uri.index");
            Route::get("$uri/create", [$controller, 'create'])->middleware("module:$module,create")->name("$uri.create");
            Route::post($uri, [$controller, 'store'])->middleware("module:$module,create")->name("$uri.store");
            Route::get("$uri/{{$param}}", [$controller, 'show'])->middleware("module:$module,view")->name("$uri.show");
            Route::get("$uri/{{$param}}/edit", [$controller, 'edit'])->middleware("module:$module,edit")->name("$uri.edit");
            Route::put("$uri/{{$param}}", [$controller, 'update'])->middleware("module:$module,edit")->name("$uri.update");
            Route::delete("$uri/{{$param}}", [$controller, 'destroy'])->middleware("module:$module,delete")->name("$uri.destroy");
        }

        // Saving checks create or edit depending on whether the lead was already assessed.
        Route::get('qualification', [QualificationController::class, 'index'])->middleware('module:sales_qualification,show')->name('qualification.index');
        Route::get('qualification/{lead}', [QualificationController::class, 'edit'])->middleware('module:sales_qualification,view')->name('qualification.edit');
        Route::put('qualification/{lead}', [QualificationController::class, 'update'])->middleware('module:sales_qualification,view')->name('qualification.update');
        Route::delete('qualification/{lead}', [QualificationController::class, 'destroy'])->middleware('module:sales_qualification,delete')->name('qualification.destroy');

        Route::get('quotations/{quotation}/print', [QuotationController::class, 'print'])->middleware('module:sales_quotations,view')->name('quotations.print');
        Route::post('quotations/{quotation}/status', [QuotationController::class, 'status'])->middleware('module:sales_quotations,edit')->name('quotations.status');
        Route::post('quotations/{quotation}/payment', [QuotationController::class, 'payment'])->middleware('module:sales_quotations,edit')->name('quotations.payment');
        Route::post('quotations/{quotation}/sample', [QuotationController::class, 'sample'])->middleware('module:sales_quotations,edit')->name('quotations.sample');
        Route::post('quotations/{quotation}/revise', [QuotationController::class, 'revise'])->middleware('module:sales_quotations,create')->name('quotations.revise');

        Route::post('followups/{followUp}/complete', [FollowUpController::class, 'complete'])->middleware('module:sales_followups,edit')->name('followups.complete');
        Route::post('followups/{followUp}/cancel', [FollowUpController::class, 'cancel'])->middleware('module:sales_followups,edit')->name('followups.cancel');

        Route::post('retention-reminders', [RetentionController::class, 'reminders'])->middleware('module:sales_followups,create')->name('retention.reminders');
        Route::post('retention/{customer}/orders', [RetentionController::class, 'storeOrder'])->middleware('module:sales_retention,create')->name('retention.orders.store');
        Route::delete('retention/{customer}/orders/{order}', [RetentionController::class, 'destroyOrder'])->middleware('module:sales_retention,delete')->name('retention.orders.destroy');
    });

    // Order Management — each screen is gated by the matching right on its module.
    Route::prefix('orders')->name('orders.')->group(function () {
        foreach ([
            'customers' => [CustomerController::class, 'orders_customers', 'customer'],
            'sales' => [SalesOrderController::class, 'orders_sales', 'salesOrder'],
        ] as $uri => [$controller, $module, $param]) {
            Route::get($uri, [$controller, 'index'])->middleware("module:$module,show")->name("$uri.index");
            Route::get("$uri/create", [$controller, 'create'])->middleware("module:$module,create")->name("$uri.create");
            Route::post($uri, [$controller, 'store'])->middleware("module:$module,create")->name("$uri.store");
            Route::get("$uri/{{$param}}", [$controller, 'show'])->middleware("module:$module,view")->name("$uri.show");
            Route::get("$uri/{{$param}}/edit", [$controller, 'edit'])->middleware("module:$module,edit")->name("$uri.edit");
            Route::put("$uri/{{$param}}", [$controller, 'update'])->middleware("module:$module,edit")->name("$uri.update");
            Route::delete("$uri/{{$param}}", [$controller, 'destroy'])->middleware("module:$module,delete")->name("$uri.destroy");
        }

        Route::post('sales/{salesOrder}/submit', [SalesOrderController::class, 'submit'])->middleware('module:orders_sales,edit')->name('sales.submit');
        Route::post('sales/{salesOrder}/stock-check', [SalesOrderController::class, 'stockCheck'])->middleware('module:orders_sales,edit')->name('sales.stock-check');
        Route::post('sales/{salesOrder}/cancel', [SalesOrderController::class, 'cancel'])->middleware('module:orders_sales,edit')->name('sales.cancel');

        Route::get('approval', [ApprovalController::class, 'index'])->middleware('module:orders_approval,show')->name('approval.index');
        Route::get('approval/{salesOrder}', [ApprovalController::class, 'show'])->middleware('module:orders_approval,view')->name('approval.show');
        Route::post('approval/{salesOrder}/approve', [ApprovalController::class, 'approve'])->middleware('module:orders_approval,edit')->name('approval.approve');
        Route::post('approval/{salesOrder}/reject', [ApprovalController::class, 'reject'])->middleware('module:orders_approval,edit')->name('approval.reject');
    });

    // Accounts — each screen is gated by the matching right on its module.
    Route::prefix('accounts')->name('accounts.')->group(function () {
        // Before the resource routes, so "product-search" isn't read as a voucher id.
        Route::get('vouchers/product-search', [VoucherController::class, 'productSearch'])->middleware('module:accounts_vouchers,show')->name('vouchers.product-search');

        // "To receive" / "To pay": bill photos uploaded at the gate, reviewed and entered in the books.
        Route::get('bills/{direction}', [\App\Http\Controllers\Accounts\BillReviewController::class, 'index'])->middleware('module:accounts_vouchers,show')
            ->whereIn('direction', ['payable', 'receivable'])->name('bill-uploads.index');
        Route::middleware('module:accounts_vouchers,edit')->group(function () {
            Route::get('bill-uploads/{upload}/edit', [\App\Http\Controllers\Accounts\BillReviewController::class, 'edit'])->name('bill-uploads.edit');
            Route::put('bill-uploads/{upload}', [\App\Http\Controllers\Accounts\BillReviewController::class, 'update'])->name('bill-uploads.update');
            Route::post('bill-uploads/{upload}/status', [\App\Http\Controllers\Accounts\BillReviewController::class, 'status'])->name('bill-uploads.status');
            Route::post('bill-uploads/{upload}/read', [\App\Http\Controllers\Accounts\BillReviewController::class, 'read'])->name('bill-uploads.read');
        });

        // Cash / UPI collection checked by an OTP mailed to the customer; whoever can record money received can use it.
        Route::middleware('module:accounts_vouchers,create')->group(function () {
            Route::post('collections', [\App\Http\Controllers\Accounts\CollectionController::class, 'store'])->name('collections.store');
            Route::get('collections/{collection}', [\App\Http\Controllers\Accounts\CollectionController::class, 'show'])->name('collections.show');
            Route::post('collections/{collection}/cancel', [\App\Http\Controllers\Accounts\CollectionController::class, 'cancel'])->name('collections.cancel');
        });

        foreach ([
            'ledgers' => [LedgerController::class, 'accounts_ledgers', 'ledger'],
            'vouchers' => [VoucherController::class, 'accounts_vouchers', 'voucher'],
        ] as $uri => [$controller, $module, $param]) {
            Route::get($uri, [$controller, 'index'])->middleware("module:$module,show")->name("$uri.index");
            Route::get("$uri/create", [$controller, 'create'])->middleware("module:$module,create")->name("$uri.create");
            Route::post($uri, [$controller, 'store'])->middleware("module:$module,create")->name("$uri.store");
            Route::get("$uri/{{$param}}", [$controller, 'show'])->middleware("module:$module,view")->name("$uri.show");
            Route::get("$uri/{{$param}}/edit", [$controller, 'edit'])->middleware("module:$module,edit")->name("$uri.edit");
            Route::put("$uri/{{$param}}", [$controller, 'update'])->middleware("module:$module,edit")->name("$uri.update");
            Route::delete("$uri/{{$param}}", [$controller, 'destroy'])->middleware("module:$module,delete")->name("$uri.destroy");
        }

        Route::get('trial-balance', TrialBalanceController::class)->middleware('module:accounts_trial_balance,view')->name('trial-balance.index');
    });

    // Documents in the company's printed format: credit / debit notes, purchase orders, delivery challans.
    Route::prefix('documents')->name('documents.')->group(function () {
        Route::get('product-search', [\App\Http\Controllers\Documents\TradeDocumentController::class, 'productSearch'])->name('product-search');
        foreach (\App\Models\TradeDocument::TYPES as $type => ['uri' => $uri, 'module' => $module]) {
            Route::controller(\App\Http\Controllers\Documents\TradeDocumentController::class)->prefix($uri)->name("$uri.")->group(function () use ($type, $module) {
                Route::get('/', 'index')->middleware("module:$module,show")->name('index')->defaults('type', $type);
                Route::get('create', 'create')->middleware("module:$module,create")->name('create')->defaults('type', $type);
                Route::post('/', 'store')->middleware("module:$module,create")->name('store')->defaults('type', $type);
                Route::get('{document}/print', 'print')->middleware("module:$module,view")->name('print')->defaults('type', $type);
                Route::get('{document}/edit', 'edit')->middleware("module:$module,edit")->name('edit')->defaults('type', $type);
                Route::put('{document}', 'update')->middleware("module:$module,edit")->name('update')->defaults('type', $type);
                Route::delete('{document}', 'destroy')->middleware("module:$module,delete")->name('destroy')->defaults('type', $type);
            });
        }
    });

    // Tax invoice and sales order in the company's printed format; rights are checked in the controller.
    Route::controller(\App\Http\Controllers\Documents\PrintController::class)->prefix('print')->name('print.')->group(function () {
        Route::get('invoice/{voucher}', 'invoice')->name('invoice');
        Route::get('invoice/{voucher}/details', 'invoiceDetails')->name('invoice.details');
        Route::put('invoice/{voucher}/details', 'saveInvoiceDetails')->name('invoice.details.save');
        Route::get('sales-order/{salesOrder}', 'salesOrder')->name('sales-order');
        Route::get('sales-order/{salesOrder}/details', 'salesOrderDetails')->name('sales-order.details');
        Route::put('sales-order/{salesOrder}/details', 'saveSalesOrderDetails')->name('sales-order.details.save');
    });

    // HR & Payroll — each screen is gated by the matching right on its HR module.
    Route::prefix('hr')->name('hr.')->group(function () {
        Route::get('employees', [EmployeeController::class, 'index'])->middleware('module:hr_employees,show')->name('employees.index');
        Route::get('employees/create', [EmployeeController::class, 'create'])->middleware('module:hr_employees,create')->name('employees.create');
        Route::post('employees', [EmployeeController::class, 'store'])->middleware('module:hr_employees,create')->name('employees.store');
        Route::get('employees/{employee}', [EmployeeController::class, 'show'])->middleware('module:hr_employees,view')->name('employees.show');
        Route::get('employees/{employee}/edit', [EmployeeController::class, 'edit'])->middleware('module:hr_employees,edit')->name('employees.edit');
        Route::put('employees/{employee}', [EmployeeController::class, 'update'])->middleware('module:hr_employees,edit')->name('employees.update');
        Route::delete('employees/{employee}', [EmployeeController::class, 'destroy'])->middleware('module:hr_employees,delete')->name('employees.destroy');

        Route::get('shifts', [ShiftController::class, 'index'])->middleware('module:hr_shifts,show')->name('shifts.index');
        Route::get('shifts/create', [ShiftController::class, 'create'])->middleware('module:hr_shifts,create')->name('shifts.create');
        Route::post('shifts', [ShiftController::class, 'store'])->middleware('module:hr_shifts,create')->name('shifts.store');
        Route::get('shifts/assign', [ShiftController::class, 'assignForm'])->middleware('module:hr_shifts,create')->name('shifts.assign');
        Route::post('shifts/assign', [ShiftController::class, 'assign'])->middleware('module:hr_shifts,create')->name('shifts.assign.store');
        Route::get('shifts/rotate', [ShiftController::class, 'rotateForm'])->middleware('module:hr_shifts,create')->name('shifts.rotate');
        Route::post('shifts/rotate', [ShiftController::class, 'rotate'])->middleware('module:hr_shifts,create')->name('shifts.rotate.store');
        Route::get('shifts/{shift}/edit', [ShiftController::class, 'edit'])->middleware('module:hr_shifts,edit')->name('shifts.edit');
        Route::put('shifts/{shift}', [ShiftController::class, 'update'])->middleware('module:hr_shifts,edit')->name('shifts.update');
        Route::delete('shifts/{shift}', [ShiftController::class, 'destroy'])->middleware('module:hr_shifts,delete')->name('shifts.destroy');

        // Saving checks create / edit / delete per row (see AttendanceController::store).
        Route::get('attendance', [AttendanceController::class, 'index'])->middleware('module:hr_attendance,show')->name('attendance.index');
        Route::post('attendance', [AttendanceController::class, 'store'])->middleware('module:hr_attendance,show')->name('attendance.store');
        Route::get('attendance/register', [AttendanceController::class, 'register'])->middleware('module:hr_attendance,view')->name('attendance.register');
        Route::get('attendance/qr', [\App\Http\Controllers\Hr\AttendanceQrController::class, 'show'])->middleware('module:hr_attendance,view')->name('attendance.qr');
        Route::post('attendance/qr', [\App\Http\Controllers\Hr\AttendanceQrController::class, 'regenerate'])->middleware('module:hr_attendance,edit')->name('attendance.qr.regenerate');

        Route::get('payroll', [PayrollController::class, 'index'])->middleware('module:hr_payroll,show')->name('payroll.index');
        Route::post('payroll', [PayrollController::class, 'store'])->middleware('module:hr_payroll,create')->name('payroll.store');
        Route::get('payroll/{run}', [PayrollController::class, 'show'])->middleware('module:hr_payroll,view')->name('payroll.show');
        Route::get('payroll/{run}/export', [PayrollController::class, 'export'])->middleware('module:hr_payroll,view')->name('payroll.export');
        Route::get('payroll/{run}/slips', [PayrollController::class, 'slips'])->middleware('module:hr_payroll,view')->name('payroll.slips');
        Route::post('payroll/{run}/recalculate', [PayrollController::class, 'recalculate'])->middleware('module:hr_payroll,edit')->name('payroll.recalculate');
        Route::post('payroll/{run}/finalize', [PayrollController::class, 'finalize'])->middleware('module:hr_payroll,edit')->name('payroll.finalize');
        Route::post('payroll/{run}/reopen', [PayrollController::class, 'reopen'])->middleware('module:hr_payroll,edit')->name('payroll.reopen');
        Route::delete('payroll/{run}', [PayrollController::class, 'destroy'])->middleware('module:hr_payroll,delete')->name('payroll.destroy');
        Route::get('payslips/{payslip}', [PayslipController::class, 'show'])->middleware('module:hr_payroll,view')->name('payslips.show');
        Route::get('payslips/{payslip}/edit', [PayslipController::class, 'edit'])->middleware('module:hr_payroll,edit')->name('payslips.edit');
        Route::put('payslips/{payslip}', [PayslipController::class, 'update'])->middleware('module:hr_payroll,edit')->name('payslips.update');
    });

    // User Management — Super Admin only.
    Route::middleware('super_admin')->prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', SubAdminController::class)->except('show');
        Route::patch('users/{user}/toggle-status', [SubAdminController::class, 'toggleStatus'])->name('users.toggle-status');
        Route::get('users/{user}/permissions', [PermissionController::class, 'edit'])->name('users.permissions.edit');
        Route::put('users/{user}/permissions', [PermissionController::class, 'update'])->name('users.permissions.update');

        Route::post('designations/bulk', [DesignationController::class, 'bulk'])->name('designations.bulk');
        Route::patch('designations/{designation}/status', [DesignationController::class, 'updateStatus'])->name('designations.status');
        Route::resource('designations', DesignationController::class)->except(['show', 'create']);

        // Settings: company details, logo, email (SMTP), WhatsApp Business API and OpenAI key.
        Route::get('settings', [\App\Http\Controllers\Admin\SettingController::class, 'index'])->name('settings.index');
        Route::put('settings/{section}', [\App\Http\Controllers\Admin\SettingController::class, 'update'])->name('settings.update');
        Route::post('settings/{section}/test', [\App\Http\Controllers\Admin\SettingController::class, 'test'])->name('settings.test');
    });
});
