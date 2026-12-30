<?php

use App\Http\Controllers\Api\Admin\AppErrorController as AdminAppErrorController;
use App\Http\Controllers\Api\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Api\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Api\Admin\BranchController as AdminBranchController;
use App\Http\Controllers\Api\Admin\CameraController as AdminCameraController;
use App\Http\Controllers\Api\Admin\CameraOptionsController;
use App\Http\Controllers\Api\Admin\CameraRecordingController;
use App\Http\Controllers\Api\Admin\CameraSettingsController;
use App\Http\Controllers\Api\CameraMediaProxyController;
use App\Http\Controllers\Api\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Api\Admin\CccdController as AdminCccdController;
use App\Http\Controllers\Api\Admin\ChatController as AdminChatController;
use App\Http\Controllers\Api\Admin\AllowanceTypeController;
use App\Http\Controllers\Api\Admin\CccdDeclarationController as AdminCccdDeclarationController;
use App\Http\Controllers\Api\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Api\Admin\VoucherScopeSettingsController;
use App\Http\Controllers\Api\Admin\ScratchCardAdminController;
use App\Http\Controllers\Api\Admin\TienLenAdminController;
use App\Http\Controllers\Api\Admin\TienLenCardDeckAdminController;
use App\Http\Controllers\Api\Admin\GameChatSettingAdminController;
use App\Http\Controllers\Api\Admin\GameVoiceSettingAdminController;
use App\Http\Controllers\Api\Admin\GameSoundPackAdminController;
use App\Http\Controllers\Api\Admin\GameStickerAdminController;
use App\Http\Controllers\Api\Admin\GamePointAdminController;
use App\Http\Controllers\Api\Admin\CollectionAdminController;
use App\Http\Controllers\Api\Admin\ReferralAdminController;
use App\Http\Controllers\Api\Admin\GameTesterController;
use App\Http\Controllers\Api\Admin\ApprovalController;
use App\Http\Controllers\Api\Admin\CustomerCompanionController as AdminCustomerCompanionController;
use App\Http\Controllers\Api\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Api\Admin\DailyRoomHoldController as AdminDailyRoomHoldController;
use App\Http\Controllers\Api\Admin\DeductionTypeController;
use App\Http\Controllers\Api\Admin\DepartmentController;
use App\Http\Controllers\Api\Admin\EmployeeController;
use App\Http\Controllers\Api\Admin\EventController as AdminEventController;
use App\Http\Controllers\Api\Admin\FcmTokenController as AdminFcmTokenController;
use App\Http\Controllers\Api\Admin\MembershipTierController as AdminMembershipTierController;
use App\Http\Controllers\Api\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Api\Admin\NotificationSettingsController as AdminNotificationSettingsController;
use App\Http\Controllers\Api\Admin\OrderController;
use App\Http\Controllers\Api\Admin\OrderPaymentController;
use App\Http\Controllers\Api\Admin\PositionController;
use App\Http\Controllers\Api\Admin\PartnerLegalDocumentController;
use App\Http\Controllers\Api\Admin\PartnerController as AdminPartnerController;
use App\Http\Controllers\Api\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Api\Admin\RoomCopyController as AdminRoomCopyController;
use App\Http\Controllers\Api\Admin\PriceBoardController as AdminPriceBoardController;
use App\Http\Controllers\Api\Admin\PriceTemplateController as AdminPriceTemplateController;
use App\Http\Controllers\Api\Admin\SampleDataController as AdminSampleDataController;
use App\Http\Controllers\Api\Admin\PromotionController as AdminPromotionController;
use App\Http\Controllers\Api\Admin\PushNotificationController as AdminPushNotificationController;
use App\Http\Controllers\Api\Admin\RatingController as AdminRatingController;
use App\Http\Controllers\Api\Admin\RoomBlockController as AdminRoomBlockController;
use App\Http\Controllers\Api\Admin\RoomController as AdminRoomController;
use App\Http\Controllers\Api\Admin\RoomPricingController as AdminRoomPricingController;
use App\Http\Controllers\Api\Admin\DailyRoomPricingController as AdminDailyRoomPricingController;
use App\Http\Controllers\Api\Admin\RoomPromotionController as AdminRoomPromotionController;
use App\Http\Controllers\Api\Admin\RoomTimeSlotController as AdminRoomTimeSlotController;
use App\Http\Controllers\Api\Admin\RoomTypeController as AdminRoomTypeController;
use App\Http\Controllers\Api\Admin\SalaryTemplateController;
use App\Http\Controllers\Api\Admin\SalaryTypeController;
use App\Http\Controllers\Api\Admin\ServiceController as AdminServiceController;
use App\Http\Controllers\Api\Admin\TagController as AdminTagController;
use App\Http\Controllers\Api\Admin\TimeSlotController as AdminTimeSlotController;
use App\Http\Controllers\Api\Admin\TimeSlotHoldController as AdminTimeSlotHoldController;
use App\Http\Controllers\Api\Admin\TtlockLockController;
use App\Http\Controllers\Api\Admin\ManualLockPasswordController;
use App\Http\Controllers\Api\Admin\UnlockController as AdminUnlockController;
use App\Http\Controllers\Api\Admin\WarehouseCategoryController;
use App\Http\Controllers\Api\Admin\WarehouseItemController;
use App\Http\Controllers\Api\Admin\WarehouseKitController;
use App\Http\Controllers\Api\Admin\WarehouseOrderStockController;
use App\Http\Controllers\Api\Admin\WarehouseStockCheckController;
use App\Http\Controllers\Api\Admin\WarehouseStockInController;
use App\Http\Controllers\Api\Admin\WarehouseStockOutController;
use App\Http\Controllers\Api\Admin\WarehouseStockReturnController;
use App\Http\Controllers\Api\Admin\WarehouseUnitController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Auth — Đăng nhập cho tài khoản quản trị/nhân viên nội bộ (App\Models\User)
| POST /api/admin/login   → Đăng nhập email + password, trả Sanctum token
| POST /api/admin/logout  → Thu hồi token hiện tại
| GET  /api/admin/me      → Thông tin admin đang đăng nhập
|
| Token này (khác với token khách hàng ở /api/auth/*) là điều kiện bắt buộc
| để gọi mọi route có middleware `admin.api` bên dưới (Chat Admin, Departments,
| Positions...). Không dùng chung token khách hàng cho các route admin.
|--------------------------------------------------------------------------
*/
Route::post('admin/login', [AdminAuthController::class, 'login'])->name('api.admin.login')->middleware('throttle:6,1');

Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin')->name('api.admin.')->group(function () {
    // Gói dịch vụ (luôn dùng được kể cả khi hết hạn): xem gói, chọn gói & thanh toán, bật tự gia hạn.
    Route::prefix('subscription')->name('subscription.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\Admin\SubscriptionController::class, 'show'])->name('show');
        Route::get('plans', [\App\Http\Controllers\Api\Admin\SubscriptionController::class, 'plans'])->name('plans');
        Route::post('checkout', [\App\Http\Controllers\Api\Admin\SubscriptionController::class, 'checkout'])->name('checkout');
        Route::get('payments', [\App\Http\Controllers\Api\Admin\SubscriptionController::class, 'payments'])->name('payments');
        Route::get('payments/{id}', [\App\Http\Controllers\Api\Admin\SubscriptionController::class, 'payment'])->whereNumber('id')->name('payments.show');
        Route::post('payments/{id}/cancel', [\App\Http\Controllers\Api\Admin\SubscriptionController::class, 'cancel'])->whereNumber('id')->name('payments.cancel');
        Route::put('auto-renew', [\App\Http\Controllers\Api\Admin\SubscriptionController::class, 'autoRenew'])->name('auto-renew');
    });

    Route::post('logout', [AdminAuthController::class, 'logout'])->name('logout');
    Route::get('me',      [AdminAuthController::class, 'me'])->name('me');

    // Vai trò/phân quyền dùng cho app quản trị — controller khóa cứng chỉ Super Admin được sử dụng.
    Route::get('permissions', [\App\Http\Controllers\Api\Admin\RolePermissionController::class, 'permissions'])->name('permissions.index');
    Route::get('roles', [\App\Http\Controllers\Api\Admin\RolePermissionController::class, 'index'])->name('roles.index');
    Route::post('roles', [\App\Http\Controllers\Api\Admin\RolePermissionController::class, 'store'])->name('roles.store');
    Route::get('roles/{role}', [\App\Http\Controllers\Api\Admin\RolePermissionController::class, 'show'])->whereNumber('role')->name('roles.show');
    Route::match(['put', 'patch'], 'roles/{role}', [\App\Http\Controllers\Api\Admin\RolePermissionController::class, 'update'])->whereNumber('role')->name('roles.update');
    Route::delete('roles/{role}', [\App\Http\Controllers\Api\Admin\RolePermissionController::class, 'destroy'])->whereNumber('role')->name('roles.destroy');
    Route::put('users/{user}/roles', [\App\Http\Controllers\Api\Admin\RolePermissionController::class, 'syncUserRoles'])->whereUuid('user')->name('users.roles.update');

    Route::middleware('partner.type:homestay')->group(function () {
    // Miễn phí tháng đầu của ký quỹ (công tắc + cấu hình, trạng thái từng đối tác) — Super Admin, xem EscrowSettingsController.
    Route::get('escrow-settings', [\App\Http\Controllers\Api\Admin\EscrowSettingsController::class, 'show'])->name('escrow-settings.show');
    Route::match(['put', 'patch'], 'escrow-settings', [\App\Http\Controllers\Api\Admin\EscrowSettingsController::class, 'update'])->name('escrow-settings.update');
    Route::get('partners/{partner}/free-trial', [\App\Http\Controllers\Api\Admin\EscrowSettingsController::class, 'partnerStatus'])->name('partners.free-trial');
    Route::post('partners/scan-dossier', [AdminPartnerController::class, 'scanDossier'])->name('partners.scan-dossier');
    Route::post('partners/{partner}/legal-documents/from-dossier', [AdminPartnerController::class, 'attachDossier'])->name('partners.legal-documents.from-dossier');
    Route::get('partners', [AdminPartnerController::class, 'index'])->name('partners.index');
    Route::post('partners', [AdminPartnerController::class, 'store'])->name('partners.store');
    Route::get('partners/{partner}', [AdminPartnerController::class, 'show'])->name('partners.show');
    Route::match(['put', 'patch'], 'partners/{partner}', [AdminPartnerController::class, 'update'])->name('partners.update');
    Route::get('partners/{partner}/contract', [AdminPartnerController::class, 'contract'])->name('partners.contract.show');
    Route::post('partners/{partner}/contract/send', [AdminPartnerController::class, 'createContract'])->name('partners.contract.send');
    Route::post('partners/{partner}/contract/addendum', [AdminPartnerController::class, 'createAddendum'])->name('partners.contract.addendum');
    Route::post('partners/{partner}/contract/platform-sign', [AdminPartnerController::class, 'platformSign'])->name('partners.contract.platform-sign');
    Route::get('partners/{partner}/contract/pdf-to-sign', [AdminPartnerController::class, 'pdfToSign'])->name('partners.contract.pdf-to-sign');
    Route::get('partners/{partner}/contract/partner-pdf-to-sign', [AdminPartnerController::class, 'partnerPdfToSign'])->name('partners.contract.partner-pdf-to-sign');
    Route::post('partners/{partner}/contract/partner-upload', [AdminPartnerController::class, 'partnerUpload'])->name('partners.contract.partner-upload');
    Route::post('partners/{partner}/contract/partner-manual-upload', [AdminPartnerController::class, 'partnerManualUpload'])->name('partners.contract.partner-manual-upload');
    Route::post('partners/{partner}/contract/confirm-hand-signed', [AdminPartnerController::class, 'confirmHandSigned'])->name('partners.contract.confirm-hand-signed');
    Route::get('partners/{partner}/contract/partner-manual-files', [AdminPartnerController::class, 'partnerManualFiles'])->name('partners.contract.partner-manual-files');
    Route::post('partners/{partner}/contract/platform-upload', [AdminPartnerController::class, 'platformUpload'])->name('partners.contract.platform-upload');
    Route::post('partners/{partner}/contract/platform-resign', [AdminPartnerController::class, 'platformResign'])->name('partners.contract.platform-resign');
    Route::get('signing-settings', [\App\Http\Controllers\Api\Admin\SigningSettingsController::class, 'show'])->name('signing-settings.show');
    Route::match(['put', 'patch'], 'signing-settings', [\App\Http\Controllers\Api\Admin\SigningSettingsController::class, 'update'])->name('signing-settings.update');
    // Điều khoản Homestay (loại partner_homestay được ép theo đường dẫn). MiniHouse dùng /api/admin/minihouse/terms/... (routes/api_minihouse.php).
    Route::get('terms/versions', [\App\Http\Controllers\Api\Admin\TermsController::class, 'versions'])->defaults('terms_type', 'partner_homestay')->name('terms.versions.index');
    Route::post('terms/versions', [\App\Http\Controllers\Api\Admin\TermsController::class, 'storeVersion'])->defaults('terms_type', 'partner_homestay')->name('terms.versions.store');
    Route::get('terms/versions/{version}', [\App\Http\Controllers\Api\Admin\TermsController::class, 'showVersion'])->defaults('terms_type', 'partner_homestay')->name('terms.versions.show');
    Route::get('terms/acceptances', [\App\Http\Controllers\Api\Admin\TermsController::class, 'acceptances'])->defaults('terms_type', 'partner_homestay')->name('terms.acceptances.index');
    Route::get('terms/acceptances/{acceptance}', [\App\Http\Controllers\Api\Admin\TermsController::class, 'showAcceptance'])->defaults('terms_type', 'partner_homestay')->name('terms.acceptances.show');
    Route::get('partners/{partner}/terms-acceptances', [\App\Http\Controllers\Api\Admin\TermsController::class, 'partnerAcceptances'])->defaults('terms_type', 'partner_homestay')->name('partners.terms-acceptances');
    Route::get('partners/{partner}/contract/signed-pdf', [AdminPartnerController::class, 'downloadSignedPdf'])->name('partners.contract.signed-pdf');
    Route::get('partners/{partner}/contract/display-pdf', [AdminPartnerController::class, 'displayPdf'])->name('partners.contract.display-pdf');
    // Link chia sẻ tải hợp đồng (kiểu Google Drive) — trang công khai /hop-dong/chia-se/{token}.
    Route::get('partners/{partner}/contract/share-links', [\App\Http\Controllers\Api\Admin\ContractShareLinkController::class, 'index'])->name('partners.contract.share-links.index');
    Route::post('partners/{partner}/contract/share-links', [\App\Http\Controllers\Api\Admin\ContractShareLinkController::class, 'store'])->name('partners.contract.share-links.store');
    Route::get('partners/{partner}/contract/share-links/{link}/accesses', [\App\Http\Controllers\Api\Admin\ContractShareLinkController::class, 'accesses'])->whereNumber('link')->name('partners.contract.share-links.accesses');
    Route::delete('partners/{partner}/contract/share-links/{link}', [\App\Http\Controllers\Api\Admin\ContractShareLinkController::class, 'destroy'])->whereNumber('link')->name('partners.contract.share-links.destroy');
    Route::get('partners/{partner}/contract/versions',[AdminPartnerController::class, 'contractVersions'])->name('partners.contract.versions.index');
    Route::post('partners/{partner}/contract/versions', [AdminPartnerController::class, 'storeContractVersion'])->name('partners.contract.versions.store');
    Route::post('partners/{partner}/contract/renew', [AdminPartnerController::class, 'renewContract'])->name('partners.contract.renew');
    Route::post('partners/{partner}/contract/terminate', [AdminPartnerController::class, 'terminateContract'])->name('partners.contract.terminate');
    Route::post('partners/{partner}/resend-credentials', [AdminPartnerController::class, 'resendCredentials'])->name('partners.resend-credentials');
    Route::post('partners/{partner}/legacy-orders/settle', [AdminPartnerController::class, 'settleLegacyOrders'])->name('partners.legacy-orders.settle');
    Route::post('partners/{partner}/suspend', [AdminPartnerController::class, 'suspend'])->name('partners.suspend');
    Route::post('partners/{partner}/reactivate', [AdminPartnerController::class, 'reactivate'])->name('partners.reactivate');
    Route::get('partners/{partner}/status-logs', [AdminPartnerController::class, 'statusLogs'])->name('partners.status-logs');
    Route::delete('partners/{partner}', [AdminPartnerController::class, 'destroy'])->name('partners.destroy');
    Route::get('partners/{partner}/financial', [AdminPartnerController::class, 'financial'])->name('partners.financial.show');
    Route::post('partners/{partner}/financial', [AdminPartnerController::class, 'updateFinancial'])->name('partners.financial.update');
    // Kênh PayOS riêng của đối tác: tiền đặt phòng online về thẳng tài khoản đối tác (chưa cấu hình → 365home thu hộ).
    Route::get('partners/{partner}/payment-channel', [\App\Http\Controllers\Api\Admin\PartnerPaymentChannelController::class, 'show'])->name('partners.payment-channel.show');
    Route::post('partners/{partner}/payment-channel', [\App\Http\Controllers\Api\Admin\PartnerPaymentChannelController::class, 'store'])->name('partners.payment-channel.store');
    Route::put('partners/{partner}/payment-channel/permission', [\App\Http\Controllers\Api\Admin\PartnerPaymentChannelController::class, 'updatePermission'])->name('partners.payment-channel.permission');
    Route::put('partners/{partner}/payment-channel/branches/{category}', [\App\Http\Controllers\Api\Admin\PartnerPaymentChannelController::class, 'storeBranch'])->whereNumber('category')->name('partners.payment-channel.branches.store');
    Route::delete('partners/{partner}/payment-channel/branches/{category}', [\App\Http\Controllers\Api\Admin\PartnerPaymentChannelController::class, 'destroyBranch'])->whereNumber('category')->name('partners.payment-channel.branches.destroy');
    Route::post('partners/{partner}/payment-channel/otp', [\App\Http\Controllers\Api\Admin\PartnerPaymentChannelController::class, 'sendOtp'])->middleware('throttle:5,1')->name('partners.payment-channel.otp');
    Route::post('partners/{partner}/payment-channel/confirm-webhook', [\App\Http\Controllers\Api\Admin\PartnerPaymentChannelController::class, 'confirmWebhook'])->name('partners.payment-channel.confirm-webhook');
    Route::get('partners/{partner}/sepay-account', [\App\Http\Controllers\Api\Admin\PartnerSePayAccountController::class, 'show'])->name('partners.sepay-account.show');
    Route::post('partners/{partner}/sepay-account', [\App\Http\Controllers\Api\Admin\PartnerSePayAccountController::class, 'store'])->name('partners.sepay-account.store');
    // Tài khoản nhận tiền theo chi nhánh: ?category_id= (show / store / delete) chọn chi nhánh; không gửi = tài khoản mặc định của đối tác.
    Route::delete('partners/{partner}/sepay-account', [\App\Http\Controllers\Api\Admin\PartnerSePayAccountController::class, 'destroy'])->name('partners.sepay-account.destroy');
    Route::get('partners/{partner}/sepay-accounts', [\App\Http\Controllers\Api\Admin\PartnerSePayAccountController::class, 'accounts'])->name('partners.sepay-accounts.index');
    Route::post('partners/{partner}/pay2s-link', [\App\Http\Controllers\Api\Admin\PartnerSePayAccountController::class, 'pay2sLinkStart'])->name('partners.pay2s-link.start');
    // Đối tác dùng "xác nhận thủ công": danh sách khoản chuyển khoản chờ xác nhận và nút xác nhận đã nhận tiền.
    Route::get('manual-payments', [\App\Http\Controllers\Api\Admin\ManualPaymentController::class, 'index'])->name('manual-payments.index');
    Route::post('manual-payments/{link}/confirm', [\App\Http\Controllers\Api\Admin\ManualPaymentController::class, 'confirm'])->whereNumber('link')->name('manual-payments.confirm');
    Route::post('partners/{partner}/pay2s-webhook', [\App\Http\Controllers\Api\Admin\PartnerSePayAccountController::class, 'pay2sWebhook'])->middleware('throttle:10,1')->name('partners.pay2s-webhook');
    Route::get('partners/{partner}/pay2s-link-check', [\App\Http\Controllers\Api\Admin\PartnerSePayAccountController::class, 'pay2sLinkCheck'])->name('partners.pay2s-link.check');
    // Đối tác tự nhập OTP ngay trong app (ACB / MB / BIDV): banks → bank (bước 1) → bank/confirm-otp (bước 2). Cùng service với trang CMS "Liên kết ngân hàng Pay2S".
    Route::get('partners/{partner}/pay2s-link/banks', [\App\Http\Controllers\Api\Admin\PartnerSePayAccountController::class, 'pay2sBanks'])->name('partners.pay2s-link.banks');
    Route::post('partners/{partner}/pay2s-link/bank', [\App\Http\Controllers\Api\Admin\PartnerSePayAccountController::class, 'pay2sBankSubmit'])->middleware('throttle:10,1')->name('partners.pay2s-link.bank');
    Route::post('partners/{partner}/pay2s-link/bank/confirm-otp', [\App\Http\Controllers\Api\Admin\PartnerSePayAccountController::class, 'pay2sBankConfirmOtp'])->middleware('throttle:10,1')->name('partners.pay2s-link.bank.confirm-otp');
    Route::get('partners/{partner}/pay2s-link/{session}', [\App\Http\Controllers\Api\Admin\PartnerSePayAccountController::class, 'pay2sLinkStatus'])->name('partners.pay2s-link.status');
    // SePay / Pay2S — cùng chức năng với các trang CMS (Super Admin): danh sách tài khoản mọi đối tác, cấu hình chung từng cổng, nhật ký giao dịch.
    Route::get('sepay-accounts', [\App\Http\Controllers\Api\Admin\PartnerSePayAccountController::class, 'index'])->name('sepay-accounts.index');
    // Tiền mặt tại quầy: giờ tự huỷ khi khách không đến + ngưỡng chống huỷ đơn; khoá / mở khoá phòng của đối tác huỷ nhiều đơn.
    Route::get('cash-payment-settings', [\App\Http\Controllers\Api\Admin\CashPaymentSettingsController::class, 'show'])->name('cash-payment-settings.show');
    Route::put('cash-payment-settings', [\App\Http\Controllers\Api\Admin\CashPaymentSettingsController::class, 'update'])->name('cash-payment-settings.update');
    Route::get('partners/{partner}/cash-cancel-lock', [\App\Http\Controllers\Api\Admin\CashPaymentSettingsController::class, 'partnerLock'])->name('partners.cash-cancel-lock.show');
    Route::post('partners/{partner}/cash-cancel-lock/release', [\App\Http\Controllers\Api\Admin\CashPaymentSettingsController::class, 'releasePartnerLock'])->name('partners.cash-cancel-lock.release');
    // Cấu hình "xác nhận thủ công" (không qua cổng): thời gian giữ đơn. Chỉ Super Admin.
    Route::get('manual-payment-settings', [\App\Http\Controllers\Api\Admin\ManualPaymentSettingsController::class, 'show'])->name('manual-payment-settings.show');
    Route::put('manual-payment-settings', [\App\Http\Controllers\Api\Admin\ManualPaymentSettingsController::class, 'update'])->name('manual-payment-settings.update');
    Route::get('payment-gateways', [\App\Http\Controllers\Api\Admin\PaymentGatewayController::class, 'index'])->name('payment-gateways.index');
    Route::get('payment-gateways/{provider}', [\App\Http\Controllers\Api\Admin\PaymentGatewayController::class, 'show'])->name('payment-gateways.show');
    Route::put('payment-gateways/{provider}', [\App\Http\Controllers\Api\Admin\PaymentGatewayController::class, 'update'])->name('payment-gateways.update');
    Route::post('payment-gateways/{provider}/test-connection', [\App\Http\Controllers\Api\Admin\PaymentGatewayController::class, 'testConnection'])->middleware('throttle:10,1')->name('payment-gateways.test-connection');
    // Thanh toán thẻ Pay2S (chỉ chi nhánh 365home): cấu hình + danh sách phiên để đối soát/hoàn tiền. Chỉ Super Admin.
    Route::get('pay2s-card/settings', [\App\Http\Controllers\Api\Admin\Pay2SCardAdminController::class, 'show'])->name('pay2s-card.settings.show');
    Route::put('pay2s-card/settings', [\App\Http\Controllers\Api\Admin\Pay2SCardAdminController::class, 'update'])->name('pay2s-card.settings.update');
    Route::post('pay2s-card/test-connection', [\App\Http\Controllers\Api\Admin\Pay2SCardAdminController::class, 'testConnection'])->middleware('throttle:10,1')->name('pay2s-card.test-connection');
    Route::get('pay2s-card/payments', [\App\Http\Controllers\Api\Admin\Pay2SCardAdminController::class, 'payments'])->name('pay2s-card.payments.index');
    Route::put('pay2s-card/enabled', [\App\Http\Controllers\Api\Admin\Pay2SCardAdminController::class, 'toggle'])->name('pay2s-card.enabled');
    Route::get('pay2s-card/payments/{id}', [\App\Http\Controllers\Api\Admin\Pay2SCardAdminController::class, 'showPayment'])->whereNumber('id')->name('pay2s-card.payments.show');
    Route::post('pay2s-card/payments/{id}/sync', [\App\Http\Controllers\Api\Admin\Pay2SCardAdminController::class, 'syncPayment'])->whereNumber('id')->middleware('throttle:20,1')->name('pay2s-card.payments.sync');
    Route::post('pay2s-card/payments/{id}/resolve', [\App\Http\Controllers\Api\Admin\Pay2SCardAdminController::class, 'resolvePayment'])->whereNumber('id')->name('pay2s-card.payments.resolve');
    // Mã thu tiền độc lập (khoản thu do admin tạo, thu qua Pay2S) — chỉ Super Admin.
    Route::get('payment-collections', [\App\Http\Controllers\Api\Admin\PaymentCollectionController::class, 'index'])->name('payment-collections.index');
    Route::post('payment-collections', [\App\Http\Controllers\Api\Admin\PaymentCollectionController::class, 'store'])->middleware('throttle:30,1')->name('payment-collections.store');
    Route::get('payment-collections/{id}', [\App\Http\Controllers\Api\Admin\PaymentCollectionController::class, 'show'])->whereNumber('id')->name('payment-collections.show');
    Route::post('payment-collections/{id}/cancel', [\App\Http\Controllers\Api\Admin\PaymentCollectionController::class, 'cancel'])->whereNumber('id')->name('payment-collections.cancel');
    Route::get('sepay-transactions', [\App\Http\Controllers\Api\Admin\SePayTransactionController::class, 'index'])->name('sepay-transactions.index');
    Route::get('sepay-transactions/{transaction}', [\App\Http\Controllers\Api\Admin\SePayTransactionController::class, 'show'])->whereNumber('transaction')->name('sepay-transactions.show');
    // Khách ghi sai nội dung chuyển khoản (giao dịch "Bị từ chối" chưa gắn đơn): xem các yêu cầu có thể gán, rồi gán để xác nhận đơn. Chỉ Super Admin.
    Route::get('sepay-transactions/{transaction}/candidates', [\App\Http\Controllers\Api\Admin\SePayTransactionController::class, 'candidates'])->whereNumber('transaction')->name('sepay-transactions.candidates');
    Route::post('sepay-transactions/{transaction}/assign', [\App\Http\Controllers\Api\Admin\SePayTransactionController::class, 'assign'])->whereNumber('transaction')->middleware('throttle:20,1')->name('sepay-transactions.assign');
    // Ký quỹ đối tác: số dư, sổ bút toán, nạp qua QR, đề xuất trừ (đồng ý / khiếu nại / chốt) — xem PartnerEscrowController.
    Route::prefix('partners/{partner}/escrow')->name('partners.escrow.')->controller(\App\Http\Controllers\Api\Admin\PartnerEscrowController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('settings', 'updateSettings')->name('settings');
        Route::get('entries', 'entries')->name('entries.index');
        Route::post('entries', 'storeEntry')->name('entries.store');
        Route::post('deposit-link', 'depositLink')->middleware('throttle:10,1')->name('deposit-link');
        Route::get('deposits', 'deposits')->name('deposits.index');
        Route::get('deductions', 'deductions')->name('deductions.index');
        Route::post('deductions', 'storeDeduction')->name('deductions.store');
        Route::post('chargebacks', 'storeChargeback')->name('chargebacks.store');
        Route::post('deductions/{deduction}/accept', 'acceptDeduction')->whereNumber('deduction')->name('deductions.accept');
        Route::post('deductions/{deduction}/dispute', 'disputeDeduction')->whereNumber('deduction')->name('deductions.dispute');
        Route::post('deductions/{deduction}/resolve', 'resolveDeduction')->whereNumber('deduction')->name('deductions.resolve');
    });
    // Bảng đối soát của tất cả đối tác trong 1 chu kỳ (mỗi đối tác 1 dòng) — xem PartnerSettlementController::exportCycle.
    Route::get('settlements/cycle/export', [\App\Http\Controllers\Api\Admin\PartnerSettlementController::class, 'exportCycle'])->name('settlements.export-cycle');
    // Đối soát hoa hồng theo kỳ: bảng đối soát, QR nộp, khiếu nại từng đơn, xác nhận chi, đơn bị giữ khoản bù — xem PartnerSettlementController.
    Route::prefix('partners/{partner}/settlements')->name('partners.settlements.')->controller(\App\Http\Controllers\Api\Admin\PartnerSettlementController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        // Áp lại tỷ lệ hoa hồng cho đơn đã phát sinh (Super Admin): xem trước + áp dụng — xem CommissionRepriceService.
        Route::post('commission-reprice/preview', 'repricePreview')->name('commission-reprice.preview');
        Route::post('commission-reprice', 'reprice')->name('commission-reprice.apply');
        Route::get('held-orders', 'heldOrders')->name('held-orders');
        Route::post('held-orders/{orderCode}/resolve', 'resolveHeldOrder')->name('held-orders.resolve');
        Route::get('{settlement}', 'show')->whereNumber('settlement')->name('show');
        Route::post('{settlement}/send', 'send')->whereNumber('settlement')->name('send');
        Route::post('{settlement}/payment-link', 'paymentLink')->middleware('throttle:10,1')->whereNumber('settlement')->name('payment-link');
        Route::post('{settlement}/dispute', 'dispute')->whereNumber('settlement')->name('dispute');
        Route::post('{settlement}/disputes/{dispute}/resolve', 'resolveDispute')->whereNumber(['settlement', 'dispute'])->name('disputes.resolve');
        Route::post('{settlement}/mark-paid', 'markPaid')->whereNumber('settlement')->name('mark-paid');
        Route::post('{settlement}/paid-out', 'paidOut')->whereNumber('settlement')->name('paid-out');
        Route::get('{settlement}/export', 'export')->whereNumber('settlement')->name('export.show');
        Route::get('{settlement}/invoice', 'invoice')->whereNumber('settlement')->name('invoice.show');
        Route::post('{settlement}/invoice', 'markInvoiced')->whereNumber('settlement')->name('invoice.store');
    });
    // Chiến dịch đồng tài trợ của 365home: đối tác đồng ý tham gia theo từng chi nhánh — xem PartnerCouponCampaignController.
    Route::get('partners/{partner}/coupon-campaigns', [\App\Http\Controllers\Api\Admin\PartnerCouponCampaignController::class, 'index'])->name('partners.coupon-campaigns.index');
    Route::put('partners/{partner}/coupon-campaigns/{coupon}/participation', [\App\Http\Controllers\Api\Admin\PartnerCouponCampaignController::class, 'update'])->whereNumber('coupon')->name('partners.coupon-campaigns.participation');
    // Yêu cầu hoàn tiền khách (đơn có tiền ở đối tác): đối tác có 24 giờ, quá hạn 365home hoàn thay rồi trừ ký quỹ — xem PartnerRefundClaimController.
    Route::get('partners/{partner}/refund-claims', [\App\Http\Controllers\Api\Admin\PartnerRefundClaimController::class, 'index'])->name('partners.refund-claims.index');
    Route::post('partners/{partner}/refund-claims/{claim}/partner-refund', [\App\Http\Controllers\Api\Admin\PartnerRefundClaimController::class, 'partnerRefund'])->whereNumber('claim')->name('partners.refund-claims.partner-refund');
    Route::post('partners/{partner}/refund-claims/{claim}/refund-on-behalf', [\App\Http\Controllers\Api\Admin\PartnerRefundClaimController::class, 'refundOnBehalf'])->whereNumber('claim')->name('partners.refund-claims.refund-on-behalf');
    Route::post('partners/{partner}/refund-claims/{claim}/cancel', [\App\Http\Controllers\Api\Admin\PartnerRefundClaimController::class, 'cancel'])->whereNumber('claim')->name('partners.refund-claims.cancel');
    Route::post('orders/{order_code}/refund-claims', [\App\Http\Controllers\Api\Admin\PartnerRefundClaimController::class, 'store'])->name('orders.refund-claims.store');
    Route::get('partners/{partner}/facilities', [AdminPartnerController::class, 'facilities'])->name('partners.facilities.index');
    Route::post('partners/{partner}/facilities', [AdminPartnerController::class, 'storeFacility'])->name('partners.facilities.store');
    Route::get('partners/{partner}/facilities/{facility}', [AdminPartnerController::class, 'showFacility'])->name('partners.facilities.show');
    Route::patch('partners/{partner}/facilities/{facility}', [AdminPartnerController::class, 'updateFacility'])->name('partners.facilities.update');
    Route::get('partners/{partner}/branch-assignments', [AdminPartnerController::class, 'branchAssignments'])->name('partners.branch-assignments.show');
    Route::put('partners/{partner}/branch-assignments', [AdminPartnerController::class, 'updateBranchAssignments'])->name('partners.branch-assignments.update');
    Route::get('partners/{partner}/user-assignments', [AdminPartnerController::class, 'userAssignments'])->name('partners.user-assignments.show');
    Route::put('partners/{partner}/user-assignments', [AdminPartnerController::class, 'updateUserAssignments'])->name('partners.user-assignments.update');

    Route::prefix('partners/{partner}/legal-documents')->name('partners.legal-documents.')->group(function () {
        Route::get('/', [PartnerLegalDocumentController::class, 'index'])->name('index');
        Route::post('/', [PartnerLegalDocumentController::class, 'store'])->name('store');
        Route::post('submit', [PartnerLegalDocumentController::class, 'submit'])->name('submit');
        // Quét giấy tờ để gợi ý giá trị các ô theo loại (không lưu) — khai báo TRƯỚC {document} để không bị bắt nhầm.
        Route::post('scan', [PartnerLegalDocumentController::class, 'scan'])->middleware('throttle:20,1')->name('scan');
        Route::post('approve-dossier', [PartnerLegalDocumentController::class, 'approveDossier'])->name('approve-dossier');
        Route::post('reject-dossier', [PartnerLegalDocumentController::class, 'rejectDossier'])->name('reject-dossier');
        Route::get('{document}', [PartnerLegalDocumentController::class, 'show'])->name('show');
        Route::post('{document}', [PartnerLegalDocumentController::class, 'update'])->name('update');
        Route::delete('{document}', [PartnerLegalDocumentController::class, 'destroy'])->name('destroy');
        Route::post('{document}/review', [PartnerLegalDocumentController::class, 'review'])->name('review');
        Route::get('{document}/download', [PartnerLegalDocumentController::class, 'download'])->name('download');
    });
    });

    // Đăng ký FCM/Expo push token cho app admin (Bearer) — KHÁC route web /admin/api/fcm-token
    // (session + CSRF, dành cho trình duyệt), xem docblock FcmTokenController.
    Route::post('fcm-token', [AdminFcmTokenController::class, 'store'])->name('fcm-token');
});

/*
|--------------------------------------------------------------------------
| Admin Chat — Nhắn tin hỗ trợ khách hàng (bảng chat_conversations/chat_messages, dùng chung
| với client — xem docblock App\Http\Controllers\Api\Admin\ChatController).
| GET  /api/admin/chat            → danh sách hội thoại (1 khách = 1 hội thoại), sắp theo tin mới nhất.
|                                    super_admin thấy hết; user khác chỉ thấy hội thoại có đơn (hoặc
|                                    tin hỗ trợ chung của khách từng đặt đơn) thuộc đúng đối tác +
|                                    chi nhánh được phép xem (User::allowedCategoryIds()) — cùng phạm
|                                    vi cho mọi route {id} bên dưới. ?categories=slug1,slug2 lọc thêm về
|                                    đúng 1 hoặc NHIỀU chi nhánh cụ thể theo SLUG (categories.slug,
|                                    chọn nhiều cách nhau bằng dấu phẩy), phải nằm trong phạm vi
|                                    quyền ở trên.
| GET  /api/admin/chat/{id}       → chi tiết + tin nhắn. ?order_code=xxx lọc đúng khung chat của 1
|                                    đơn (mỗi đơn 1 khung riêng); không truyền = lấy tất cả (mọi đơn
|                                    trộn chung, hành vi cũ). Mỗi tin nhắn trả về kèm sẵn
|                                    order_code/room_name để biết đang nói về đơn nào.
| GET  /api/admin/chat/{id}/orders → danh sách các đơn khách đã nhắn hỗ trợ trong hội thoại này
| POST /api/admin/chat/{id}/messages → admin gửi tin. Body: body (required), order_code (tuỳ chọn —
|                                    trả lời đúng khung chat của 1 đơn cụ thể; không truyền = tin
|                                    hỗ trợ chung, order_id = null)
| POST /api/admin/chat/{id}/read  → đánh dấu admin đã đọc hết tin từ khách
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/chat')->name('api.admin.chat.')->group(function () {
    Route::get('/',                       [AdminChatController::class, 'index'])->name('index');
    Route::get('/{id}',                   [AdminChatController::class, 'show'])->name('show');
    Route::get('/{id}/orders',            [AdminChatController::class, 'orders'])->name('orders');
    Route::post('/{id}/messages',         [AdminChatController::class, 'send'])->name('send');
    Route::post('/{id}/read',             [AdminChatController::class, 'read'])->name('read');
});

/*
|--------------------------------------------------------------------------
| Admin Notifications — Thông báo cho admin (bảng `notifications` chuẩn Laravel qua Notifiable trên
| App\Models\User — xem docblock Api\Admin\NotificationController). Gửi qua
| App\Services\AdminNotificationService::notify(), 4 loại (field 'type' trong response):
|   - order    → đơn mới (CHỈ sau khi thanh toán thành công, đủ hoặc cọc) / đổi trạng thái đơn
|   - chat     → khách gửi tin nhắn (gắn đơn hoặc hỗ trợ chung), kèm conversation_id
|   - checkin  → khách mở cổng TTLock lần đầu (chỉ chi nhánh có đăng ký TTLock)
|   - checkout → khách mở cổng TTLock lần 2 trở đi
| Cùng dữ liệu với chuông thông báo Filament (route web /admin/notifications/unread-count), chỉ là
| cách đọc khác.
| GET    /api/admin/notifications      → ?unread=1&per_page= — kèm unread_count
| GET    /api/admin/notifications/{id} → chi tiết, tự đánh dấu đã đọc
| DELETE /api/admin/notifications/{id} → xóa 1 thông báo
| DELETE /api/admin/notifications      → xóa nhiều, body { "ids": ["...", "..."] }
|
| Realtime: có thông báo mới → App\Services\AdminNotificationRealtimeService bắn tín hiệu
| 'admin_notification.new' vào phòng Socket.IO 'admin:notifications' (client subscribe qua sự kiện
| 'subscribe:admin-notifications', xem websocket/server.js) — nhận tín hiệu thì tự gọi lại GET
| /api/admin/notifications để làm mới danh sách (không đẩy sẵn nội dung qua socket).
|--------------------------------------------------------------------------
*/
// GET/PUT /api/admin/notification-settings — cài đặt nhận thông báo theo tài khoản
// { enabled, types: { order, payment, chat, stay, approval, partner, subscription, app_error } }.
// GET /api/admin/notifications thêm ?type= / ?exclude_type= (nhóm, phân tách bằng dấu phẩy) và trả
// unread_by_type (số chưa đọc từng nhóm) bên cạnh unread_count.
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/notification-settings')->name('api.admin.notification-settings.')->group(function () {
    Route::get('/', [AdminNotificationSettingsController::class, 'show'])->name('show');
    Route::put('/', [AdminNotificationSettingsController::class, 'update'])->name('update');
});

Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/notifications')->name('api.admin.notifications.')->group(function () {
    Route::get('/', [AdminNotificationController::class, 'index'])->name('index');
    Route::delete('/', [AdminNotificationController::class, 'destroyMany'])->name('destroyMany');
    Route::get('/{id}', [AdminNotificationController::class, 'show'])->name('show');
    Route::delete('/{id}', [AdminNotificationController::class, 'destroy'])->name('destroy');
});

/*
|--------------------------------------------------------------------------
| App Errors — Lỗi app tự báo (POST /api/app-error-reports → bảng `app_errors`), CHỈ super_admin.
| Tách riêng khỏi Admin Notifications ở trên để không làm loãng thông báo nghiệp vụ — xem docblock
| App\Http\Controllers\Api\Admin\AppErrorController.
| GET    /api/admin/app-errors              → ?status=open|resolved|all&module=&kind=&per_page= — kèm open_count
| GET    /api/admin/app-errors/modules      → các mục nghiệp vụ (orders, payments...) kèm số lỗi, để lọc/nhóm
| GET    /api/admin/app-errors/{id}         → chi tiết, kèm detail (stack trace / body response lỗi)
| POST   /api/admin/app-errors/{id}/resolve → đánh dấu đã xử lý (app báo lại thì tự mở lại)
| DELETE /api/admin/app-errors/{id}         → xóa hẳn
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/app-errors')->name('api.admin.app-errors.')->group(function () {
    Route::get('/', [AdminAppErrorController::class, 'index'])->name('index');
    Route::get('/modules', [AdminAppErrorController::class, 'modules'])->name('modules');
    Route::get('/{id}', [AdminAppErrorController::class, 'show'])->whereNumber('id')->name('show');
    Route::post('/{id}/resolve', [AdminAppErrorController::class, 'resolve'])->whereNumber('id')->name('resolve');
    Route::delete('/{id}', [AdminAppErrorController::class, 'destroy'])->whereNumber('id')->name('destroy');
});

/*
|--------------------------------------------------------------------------
| Push Notification — Gửi thông báo đẩy (FCM) thủ công đến khách hàng (bảng notification_fcm/
| notification_fcm_recipients) — tương đương form "Push Notification" ở Filament CMS
| (App\Filament\Resources\NotificationFcmResource), dùng cho admin app riêng (Bearer token) — xem
| docblock App\Http\Controllers\Api\Admin\PushNotificationController.
| GET    /api/admin/push-notification      → Danh sách (?search=&sent_for=&status=pending|sent&per_page=)
| GET    /api/admin/push-notification/{id} → Chi tiết (kèm customer_ids để tiền điền form sửa)
| POST   /api/admin/push-notification → body:
|   - title (bắt buộc), body (bắt buộc)
|   - sent_for: 'all' (mọi khách hàng đang có token thiết bị) | 'users' (chọn danh sách cụ thể)
|   - customer_ids[] (bắt buộc nếu sent_for=users) — id lấy từ GET /api/admin/customers?search=
|     (tìm theo tên hoặc số điện thoại)
|   - scheduled_at (tuỳ chọn) — để trống hoặc quá khứ = gửi ngay; thời điểm tương lai = lên lịch,
|     App\Console\Commands\SendScheduledNotificationsCommand (cron mỗi phút) sẽ gửi khi đến giờ.
| PUT    /api/admin/push-notification/{id} → Sửa (body giống POST) — CHỈ khi thông báo chưa gửi
|   (đang lên lịch chờ); nếu đã gửi rồi trả 422, dùng resend thay thế.
| POST   /api/admin/push-notification/{id}/resend → Gửi lại (tạo bản ghi mới, giữ nguyên lịch sử
|   bản gốc) — áp dụng cho cả thông báo đã gửi lẫn đang chờ. Body tuỳ chọn (bỏ trống = giữ nguyên
|   bản gốc): title, body, sent_for, customer_ids[], scheduled_at.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin')->name('api.admin.')->group(function () {
    Route::get('push-notification', [AdminPushNotificationController::class, 'index'])->name('push-notification.index');
    Route::get('push-notification/{id}', [AdminPushNotificationController::class, 'show'])->name('push-notification.show');
    Route::post('push-notification', [AdminPushNotificationController::class, 'store'])->name('push-notification.store');
    Route::put('push-notification/{id}', [AdminPushNotificationController::class, 'update'])->name('push-notification.update');
    Route::post('push-notification/{id}/resend', [AdminPushNotificationController::class, 'resend'])->name('push-notification.resend');
});

/*
|--------------------------------------------------------------------------
| Employee — Dữ liệu nền tảng cho module Nhân viên (Phòng ban / Chức danh)
| GET    /api/admin/departments      → Danh sách phòng ban (?all=1 để lấy cả inactive)
| POST   /api/admin/departments      → Tạo phòng ban mới (dùng cho nút "+" trên form)
| PUT    /api/admin/departments/{id} → Cập nhật phòng ban
| DELETE /api/admin/departments/{id} → Xoá phòng ban
| (Positions tương tự, đổi "departments" → "positions")
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin')->name('api.admin.')->group(function () {
    Route::prefix('departments')->name('departments.')->group(function () {
        Route::get('/',      [DepartmentController::class, 'index'])->name('index');
        Route::post('/',     [DepartmentController::class, 'store'])->name('store');
        Route::put('/{id}',  [DepartmentController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [DepartmentController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });

    Route::prefix('positions')->name('positions.')->group(function () {
        Route::get('/',      [PositionController::class, 'index'])->name('index');
        Route::post('/',     [PositionController::class, 'store'])->name('store');
        Route::put('/{id}',  [PositionController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [PositionController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });
});

/*
|--------------------------------------------------------------------------
| Employee — Cấu hình lương (Loại lương / Phụ cấp / Giảm trừ / Mẫu lương)
| Dùng cho tab "Thiết lập lương" trên form Nhân viên. 4 API danh mục
| (salary-types, allowance-types, deduction-types) có CRUD giống departments/positions.
| salary-templates gộp sẵn 1 loại lương + lương cơ bản + phụ cấp/giảm trừ áp dụng.
|
| Nhân viên (bảng employees) tham chiếu trực tiếp tới salary_type_id/salary_template_id
| + có 2 bảng pivot employee_allowances/employee_deductions riêng (ghi đè theo từng nhân viên) —
| xem nhóm route "Employee" ngay bên dưới.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin')->name('api.admin.')->group(function () {
    Route::prefix('salary-types')->name('salary-types.')->group(function () {
        Route::get('/',        [SalaryTypeController::class, 'index'])->name('index');
        Route::post('/',       [SalaryTypeController::class, 'store'])->name('store');
        Route::put('/{id}',    [SalaryTypeController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [SalaryTypeController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });

    Route::prefix('allowance-types')->name('allowance-types.')->group(function () {
        Route::get('/',        [AllowanceTypeController::class, 'index'])->name('index');
        Route::post('/',       [AllowanceTypeController::class, 'store'])->name('store');
        Route::put('/{id}',    [AllowanceTypeController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [AllowanceTypeController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });

    Route::prefix('deduction-types')->name('deduction-types.')->group(function () {
        Route::get('/',        [DeductionTypeController::class, 'index'])->name('index');
        Route::post('/',       [DeductionTypeController::class, 'store'])->name('store');
        Route::put('/{id}',    [DeductionTypeController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [DeductionTypeController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });

    Route::prefix('salary-templates')->name('salary-templates.')->group(function () {
        Route::get('/',        [SalaryTemplateController::class, 'index'])->name('index');
        Route::get('/{id}',    [SalaryTemplateController::class, 'show'])->name('show')->whereNumber('id');
        Route::post('/',       [SalaryTemplateController::class, 'store'])->name('store');
        Route::put('/{id}',    [SalaryTemplateController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [SalaryTemplateController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });
});

/*
|--------------------------------------------------------------------------
| Branches / Rooms — dữ liệu nền để admin chọn khi tạo/sửa đơn (room_id)
| GET /api/admin/branches → chi nhánh CHA (parent_id=null, category_type=product) theo đối tác;
|                            super_admin thấy tất cả. Dùng khi user có nhiều chi nhánh cần chọn lọc.
| GET /api/admin/rooms    → id/name/slug các phòng đang hoạt động (is_activated=true) theo đối tác;
|                            ?categories={slug chi nhánh} lọc thêm đúng 1 chi nhánh (gồm danh mục con).
| GET /api/admin/rooms/{id}/time-slots
|                          → khung giờ x ngày của 1 phòng, mặc định 10 ngày — dùng ?offset_days= để
|                            xem thêm 10 ngày tiếp theo, hoặc ?offset_days=-10 để xem 10 ngày TRƯỚC
|                            hôm nay (xem docblock RoomController::timeSlots()).
| GET /api/admin/rooms/time-slots (KHÔNG có {id})
|                          → dạng LƯỚI NHIỀU PHÒNG x 1 NGÀY (tab "Lưới ngày") — bắt buộc ?categories=
|                            (slug chi nhánh) hoặc ?room_ids[]=, kèm ?date= (mặc định hôm nay). Cùng
|                            công thức trạng thái với dạng 1-phòng ở trên nên luôn khớp nhau — xem
|                            docblock RoomController::timeSlots().
| POST/DELETE /api/admin/rooms/{id}/time-slot-hold
|                          → giữ/bỏ giữ tạm 1 ô khung giờ x ngày khi admin đang chọn (chưa bấm tạo
|                            đơn) — dùng CHUNG kho dữ liệu + kênh realtime với khách hàng
|                            (TimeSlotHoldController) nhưng định danh bằng chính token admin
|                            ("admin:{user_id}"), không nhận session_id từ client.
| GET /api/admin/rooms/{id}/dates
|                          → lịch phòng theo NGÀY (styles=2) — ?month=YYYY-MM (calendar) hoặc
|                            ?from=&to= (xem trước 1 khoảng, có subtotal/deposit/holding).
| GET /api/admin/rooms/{id}/date-pricing        → THIẾT LẬP giá theo ngày (styles=2): giá gốc, options
|                            KM/phụ thu/mã, từng ngày override_price/final_price/promotion_ids/...
| POST /api/admin/rooms/{id}/date-pricing/bulk  → sửa hàng loạt theo khoảng ngày + lọc thứ (weekdays[]
|                            1=T2…7=CN): set_price/clear_price/attach_promotions/detach_promotions/
|                            attach_coupons/detach_coupons/clear.
| PUT/DELETE /api/admin/rooms/{id}/date-pricing/{Y-m-d} → thay thế / xoá thiết lập 1 ngày.
|                          Cùng service ghi với lịch ở /homestay/admin/books — xem docblock
|                          App\Http\Controllers\Api\Admin\DailyRoomPricingController.
| POST/DELETE /api/admin/rooms/{id}/hold
|                          → giữ/bỏ giữ tạm 1 khoảng ngày cho phòng theo NGÀY — cùng nguyên tắc với
|                            time-slot-hold ở trên (định danh admin:{user_id}, dùng chung kho dữ
|                            liệu + kênh realtime với DailyRoomHoldController khách hàng).
| PATCH /api/admin/rooms/{id}/status
|                          → bật/tắt trạng thái hoạt động của phòng (body: status — boolean), map
|                            xuống cột `is_activated` trong bảng products (xem docblock
|                            App\Http\Controllers\Api\Admin\ProductController::updateStatus()).
| PATCH /api/admin/rooms/{id}/room-type
|                          → gán/đổi Danh mục phòng cho 1 phòng (body: room_type_id, nullable để gỡ),
|                            map xuống cột `room_type_id` trong bảng products — xem docblock
|                            App\Http\Controllers\Api\Admin\ProductController::updateRoomType().
| DELETE /api/admin/rooms/{id}/room-type/{roomTypeId}
|                          → gỡ danh mục phòng khỏi 1 phòng — YÊU CẦU đúng roomTypeId đang gán, xem
|                            docblock App\Http\Controllers\Api\Admin\ProductController::destroyRoomType().
| PATCH /api/admin/rooms/{id}/confirm-cleaning
|                          → nhân viên xác nhận đã dọn xong (housekeeping_status: cleaning→available),
|                            xem docblock App\Http\Controllers\Api\Admin\ProductController::confirmCleaning().
| POST /api/admin/rooms/{id}/unlock
|                          → admin mở cổng TTLock từ xa cho 1 phòng, KHÔNG cần đơn hàng (khác POST
|                            /api/admin/orders/{order_code}/unlock — dùng khi cần vào phòng ngoài
|                            luồng nhận/trả phòng). Chỉ cho phép khi chi nhánh của phòng đã đăng ký
|                            tài khoản TTLock đang hoạt động, xem docblock
|                            App\Http\Controllers\Api\Admin\ProductController::unlock().
| GET /api/admin/rooms/{id}/time-slots/overview
|                          → giống rooms/{id}/time-slots nhưng KHÔNG có price/final_price/
|                            has_promotion/is_increase/promotions (xem RoomController::
|                            timeSlotsOverview()).
| GET  /api/admin/rooms/{id}/copy/preview?quantity=&start_number= + POST /api/admin/rooms/{id}/copy
|                          → sao chép phòng thành N phòng mới (chỉ Super Admin), xem docblock
|                            App\Http\Controllers\Api\Admin\RoomCopyController.
| GET /api/admin/rooms/{id}/block
|                          → danh sách đang khoá cho màn "Khoá phòng" (?month=YYYY-MM hoặc ?from=&to=;
|                            bỏ trống = từ hôm nay). styles=2: blocked_ranges/blocked_dates/partial_dates;
|                            styles=1: slots[].blocked_dates + blocked_dates gộp.
| POST/DELETE /api/admin/rooms/{id}/block
|                          → khoá/mở khoá lịch phòng. styles=1: body room_time_slot_ids[]+date_from+
|                            date_to (ghi room_time_slots.settings.blocked_dates). styles=2: body
|                            date_from+date_to (ghi products.room_config.blocked_ranges) — xem
|                            docblock App\Http\Controllers\Api\Admin\RoomBlockController.
| PATCH /api/admin/rooms/{id}/booking-settings
|                          → cấu hình đặt phòng: full_booking_discount/bulk_discount_rules/
|                            room_config (như discount-settings nhưng cho 1 phòng) + deposit_1_night/
|                            deposit_multi_night/deposit_min_nights/default_checkin/default_checkout
|                            (xem docblock ProductController::updateBookingSettings()).
| POST /api/admin/rooms/{id}/promotions/bulk → gán/thay/gỡ NHIỀU ưu đãi cho NHIỀU khung giờ (hoặc mọi khung) trong 1 lần
| GET/POST/DELETE /api/admin/rooms/{id}/promotions
|                          → gán/gỡ ưu đãi (Promotion) cho 1 khung giờ của phòng (bảng pivot
|                            promotion_room_time_slot) — xem RoomPromotionController.
| GET/POST /api/admin/rooms/{id}/pricing
|                          → gộp XEM + SỬA giá khung giờ (room_time_slots) VÀ điều kiện giảm giá
|                            (full_booking_discount/bulk_discount_rules/room_config/deposit_1_night/
|                            deposit_multi_night/deposit_min_nights/default_checkin/default_checkout)
|                            cho 1 phòng — xem RoomPricingController.
| DELETE /api/admin/rooms/{id}/pricing/bulk-discount-rules → xoá TOÀN BỘ bulk_discount_rules (styles=1)
| DELETE /api/admin/rooms/{id}/pricing/bulk-discount-rules/{ruleId} → xoá 1 rule (ruleId = 'id' trả
|                          về ở discount_settings.bulk_discount_rules, xem mapBulkDiscountRules())
| DELETE /api/admin/rooms/{id}/pricing/room-time-slots/{roomTimeSlotId} → gỡ hẳn 1 khung giờ khỏi
|                          phòng (xoá bản ghi room_time_slots theo ĐÚNG id của nó — chính là
|                          'room_time_slot_id' trả về ở GET .../pricing, KHÔNG PHẢI timeslot_id —
|                          styles=1)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin')->name('api.admin.')->group(function () {
    Route::get('branches', [AdminBranchController::class, 'index'])->name('branches.index');
    Route::get('rooms',    [AdminRoomController::class, 'index'])->name('rooms.index');
    Route::get('rooms/{id}/pricing',   [AdminRoomPricingController::class, 'show'])->name('rooms.pricing.show');
    Route::post('rooms/{id}/pricing',  [AdminRoomPricingController::class, 'update'])->name('rooms.pricing.update');
    Route::delete('rooms/{id}/pricing/bulk-discount-rules', [AdminRoomPricingController::class, 'deleteBulkDiscountRules'])->name('rooms.pricing.bulk-discount-rules.destroy');
    Route::delete('rooms/{id}/pricing/bulk-discount-rules/{ruleId}', [AdminRoomPricingController::class, 'deleteBulkDiscountRule'])->name('rooms.pricing.bulk-discount-rules.destroy-one');
    Route::delete('rooms/{id}/pricing/room-time-slots/{roomTimeSlotId}', [AdminRoomPricingController::class, 'deleteTimeSlot'])->name('rooms.pricing.room-time-slots.destroy');
    // Laravel/Symfony KHÔNG hỗ trợ {id?} optional khi còn segment TĨNH phía sau nó trong cùng URI
    // (vd rooms/{id?}/time-slots) — optional param chỉ thực sự optional khi nó là segment CUỐI
    // CÙNG của route, nếu không .../rooms/time-slots (bỏ id) vẫn bị 404 ở tầng router dù controller
    // đã nhận $id nullable. Phải đăng ký 2 route TĨNH riêng biệt trỏ cùng 1 action — route không có
    // {id} sẽ tự gọi action với $id=null (đúng default của tham số) vì URI đó không có phần tử nào
    // để bind vào $id cả. Route KHÔNG có {id} chuyển sang dạng LƯỚI NHIỀU PHÒNG x 1 NGÀY (bắt buộc
    // categories/room_ids[]) — xem docblock RoomController::timeSlots().
    Route::get('rooms/time-slots', [AdminRoomController::class, 'timeSlots'])->name('rooms.time-slots.grid');
    Route::get('rooms/{id}/time-slots', [AdminRoomController::class, 'timeSlots'])->name('rooms.time-slots');
    Route::get('rooms/time-slots/overview', [AdminRoomController::class, 'timeSlotsOverview'])->name('rooms.time-slots.overview.grid');
    Route::get('rooms/{id}/time-slots/overview', [AdminRoomController::class, 'timeSlotsOverview'])->name('rooms.time-slots.overview');
    Route::post('rooms/{id}/time-slot-hold',   [AdminTimeSlotHoldController::class, 'hold'])->name('rooms.time-slot-hold');
    Route::delete('rooms/{id}/time-slot-hold', [AdminTimeSlotHoldController::class, 'release'])->name('rooms.time-slot-hold.release');
    Route::get('rooms/{id}/dates', [AdminRoomController::class, 'dates'])->name('rooms.dates');
    Route::get('rooms/{id}/date-pricing', [AdminDailyRoomPricingController::class, 'show'])->name('rooms.date-pricing.show');
    Route::post('rooms/{id}/date-pricing/bulk', [AdminDailyRoomPricingController::class, 'bulk'])->name('rooms.date-pricing.bulk');
    Route::put('rooms/{id}/date-pricing/{date}', [AdminDailyRoomPricingController::class, 'update'])
        ->where('date', '\d{4}-\d{2}-\d{2}')->name('rooms.date-pricing.update');
    Route::delete('rooms/{id}/date-pricing/{date}', [AdminDailyRoomPricingController::class, 'destroy'])
        ->where('date', '\d{4}-\d{2}-\d{2}')->name('rooms.date-pricing.destroy');
    Route::post('rooms/{id}/hold',   [AdminDailyRoomHoldController::class, 'hold'])->name('rooms.daily-hold');
    Route::delete('rooms/{id}/hold', [AdminDailyRoomHoldController::class, 'release'])->name('rooms.daily-hold.release');
    Route::patch('rooms/{id}/status', [AdminProductController::class, 'updateStatus'])->name('rooms.status');
    Route::patch('rooms/{id}/room-type', [AdminProductController::class, 'updateRoomType'])->name('rooms.room-type');
    Route::delete('rooms/{id}/room-type/{roomTypeId}', [AdminProductController::class, 'destroyRoomType'])->name('rooms.room-type.destroy');
    Route::patch('rooms/{id}/confirm-cleaning', [AdminProductController::class, 'confirmCleaning'])->name('rooms.confirm-cleaning');
    Route::post('rooms/{id}/unlock', [AdminProductController::class, 'unlock'])->name('rooms.unlock');
    Route::get('rooms/{id}/copy/preview', [AdminRoomCopyController::class, 'preview'])->name('rooms.copy.preview');
    Route::post('rooms/{id}/copy', [AdminRoomCopyController::class, 'copy'])->name('rooms.copy');
    Route::post('rooms/emergency-lock/bulk', [AdminProductController::class, 'bulkEmergencyLock'])->name('rooms.emergency-lock.bulk');
    Route::post('rooms/{id}/emergency-lock', [AdminProductController::class, 'emergencyLock'])->name('rooms.emergency-lock');
    Route::delete('rooms/{id}/emergency-lock', [AdminProductController::class, 'releaseEmergencyLock'])->name('rooms.emergency-lock.release');
    Route::get('rooms/{id}/block',    [AdminRoomBlockController::class, 'index'])->name('rooms.block.index');
    Route::post('rooms/{id}/block',   [AdminRoomBlockController::class, 'block'])->name('rooms.block');
    Route::delete('rooms/{id}/block', [AdminRoomBlockController::class, 'unblock'])->name('rooms.block.release');
    Route::patch('rooms/{id}/booking-settings', [AdminProductController::class, 'updateBookingSettings'])->name('rooms.booking-settings');
    Route::get('rooms/{id}/promotions',    [AdminRoomPromotionController::class, 'index'])->name('rooms.promotions.index');
    Route::post('rooms/{id}/promotions',   [AdminRoomPromotionController::class, 'store'])->name('rooms.promotions.store');
    Route::post('rooms/{id}/promotions/bulk', [AdminRoomPromotionController::class, 'bulk'])->name('rooms.promotions.bulk');
    Route::delete('rooms/{id}/promotions/{promotionId}', [AdminRoomPromotionController::class, 'destroy'])->name('rooms.promotions.destroy');

    // Mở BẤT KỲ khóa TTLock nào (mọi chi nhánh), KHÔNG cần gắn đơn hàng/phòng — bản API của nút
    // "Mở khóa ngay" trên Modules\TTLock\App\Filament\Pages\LockDashboard, xem
    // App\Http\Controllers\Api\Admin\TtlockLockController.
    Route::get('ttlock/locks', [TtlockLockController::class, 'index'])->name('ttlock.locks.index');
    Route::post('ttlock/locks/unlock', [TtlockLockController::class, 'unlock'])->name('ttlock.locks.unlock');

    // Mật khẩu khóa thủ công (Pass cổng/Pass phòng) + "Cấp mã mở hàng loạt" qua TTLock — bản API
    // của bảng Khóa thủ công trong trang Khóa cổng, xem App\Http\Controllers\Api\Admin\ManualLockPasswordController.
    Route::get('manual-lock-passwords', [ManualLockPasswordController::class, 'index'])->name('manual-lock-passwords.index');
    Route::get('manual-lock-passwords/ttlock-options', [ManualLockPasswordController::class, 'ttlockOptions'])->name('manual-lock-passwords.ttlock-options');
    Route::post('manual-lock-passwords/ttlock-issue', [ManualLockPasswordController::class, 'ttlockIssue'])->name('manual-lock-passwords.ttlock-issue');
    Route::get('manual-lock-passwords/{id}', [ManualLockPasswordController::class, 'show'])->whereNumber('id')->name('manual-lock-passwords.show');
    Route::match(['put', 'patch'], 'manual-lock-passwords/{id}', [ManualLockPasswordController::class, 'update'])->whereNumber('id')->name('manual-lock-passwords.update');
    Route::delete('manual-lock-passwords/{id}', [ManualLockPasswordController::class, 'destroy'])->whereNumber('id')->name('manual-lock-passwords.destroy');
});

/*
|--------------------------------------------------------------------------
| Categories — Quản lý CHI NHÁNH (parent_id=null) và KHU VỰC (parent_id=id chi nhánh),
| category_type luôn 'product' — xem docblock App\Http\Controllers\Api\Admin\CategoryController.
| GET    /api/admin/categories          → ?parent_id= (bỏ trống=chi nhánh gốc, 1 id=khu vực con,
|                                          'all'=phẳng hết) + ?search= + ?partner_id= (uuid —
|                                          chỉ chi nhánh của 1 đối tác, kèm khu vực con)
| GET    /api/admin/categories/tree     → toàn bộ chi nhánh + khu vực con, dạng CÂY lồng nhau
|                                          (children[]) — cùng phạm vi hiển thị với field
|                                          "categories" ở POST /api/admin/login. Dùng cho FE hiển
|                                          thị dropdown/tree chọn "Thuộc chi nhánh".
|                                          ?categories={slug,...} → chỉ trả (những) chi nhánh đó
|                                          kèm khu vực con của nó, giống ?categories= của các API
|                                          admin khác (dashboard/kpi-stats, rankings, rooms).
|                                          ?partner_id= lọc theo đối tác như trên.
| Mỗi item đều kèm partner {id, name} — lấy theo CHI NHÁNH GỐC (khu vực con kế thừa).
| Tài liệu đầy đủ: docs/api/categories-branch-api.md
| GET    /api/admin/categories/{id}     → chi tiết 1 chi nhánh/khu vực
| POST   /api/admin/categories          → tạo (multipart/form-data nếu có ảnh)
| PUT|POST /api/admin/categories/{id}   → sửa (POST khi cần gửi kèm ảnh, PHP không tự parse
|                                          multipart cho method PUT thật)
| DELETE /api/admin/categories/{id}     → xoá — CHẶN nếu còn khu vực con / đang gán quyền nhân
|                                          viên / còn phòng hoặc đơn đặt phòng gắn vào
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/categories')->name('api.admin.categories.')->group(function () {
    Route::get('/',        [AdminCategoryController::class, 'index'])->name('index');
    Route::get('/tree',    [AdminCategoryController::class, 'tree'])->name('tree');
    Route::get('/{id}',    [AdminCategoryController::class, 'show'])->name('show')->whereNumber('id');
    Route::post('/',       [AdminCategoryController::class, 'store'])->name('store');
    Route::put('/{id}',    [AdminCategoryController::class, 'update'])->name('update')->whereNumber('id');
    Route::post('/{id}',   [AdminCategoryController::class, 'update'])->name('update.multipart')->whereNumber('id');
    Route::delete('/{id}', [AdminCategoryController::class, 'destroy'])->name('destroy')->whereNumber('id');
});

/*
|--------------------------------------------------------------------------
| Orders — Danh sách đơn đặt phòng theo đối tác của tài khoản đang đăng nhập
| GET /api/admin/orders      → lọc tự động theo users.partner_id (super_admin xem hết); hỗ trợ
|                               thêm ?filter[branch_id|categories|room_id|status|payment_method|
|                               search|from|to|checkin_date|checkout_date]=... (hoặc param phẳng
|                               tương đương, vd ?branch_id=.../?categories=... — xem docblock
|                               OrderController::index()) + per_page
|
| Realtime — Socket.IO 'admin:orders' (subscribe qua 'subscribe:admin-orders', xem
| websocket/server.js): mỗi khi có đơn tạo/đổi trạng thái/xoá (bất kể qua API này, Filament, webhook
| PayOS, hay cron hết hạn đơn — nguồn DUY NHẤT là App\Observers\OrderObserver, không sót nơi nào),
| server bắn tín hiệu 'admin_order.changed' { order_code, event: 'created'|'status_changed'|'deleted' }
| vào phòng này — KHÔNG kèm dữ liệu đơn, client nhận tín hiệu thì tự gọi lại GET /api/admin/orders
| (danh sách) và/hoặc dashboard/kpi-stats để làm mới, luôn đúng phạm vi quyền của chính admin đó.
| Dùng CHUNG 1 tín hiệu cho cả màn danh sách đơn lẫn dashboard/KPI — cả 2 chỉ cần tự refetch API
| của riêng mình khi nhận được, không cần tín hiệu riêng cho từng màn.
|
| POST /api/admin/orders                    → tạo đơn hộ khách (vãng lai hoặc đã là thành viên)
| POST /api/admin/orders/preview            → tính giá đơn MỚI, KHÔNG tạo/giữ chỗ (dry-run) — body
|                                              giống hệt POST /api/admin/orders, trả về đúng khối
|                                              summary/guest_surcharge/system_discount/deposit như
|                                              response tạo đơn, không có 'order'. Gọi lại liên tục
|                                              không tác dụng phụ — xem docblock BookingController::preview().
| GET /api/admin/orders/{order_code}        → chi tiết đầy đủ 1 đơn (items, dịch vụ, CCCD khách
|                                              chính + khách đi cùng ĐÃ LƯU, cọc, mốc thời gian
|                                              thanh toán/nhận-trả phòng, người tạo đơn) — xem
|                                              ngay không cần gửi kèm request cập nhật.
| PUT|POST /api/admin/orders/{order_code}   → sửa đơn (ghi chú, trạng thái, CCCD, khung giờ, phụ thu/
|                                              tổng tiền tay, ĐỔI PHÒNG) — tra theo order_code, KHÔNG
|                                              phải id nội bộ. Nhận CẢ PUT lẫn POST — dùng POST khi
|                                              cần gửi multipart/form-data kèm file (PHP không tự
|                                              parse form-data cho method PUT thật, kể cả không có file).
|                                              Đổi phòng: gửi kèm 'room_id' (id phòng đích) cùng với
|                                              'type' + slots[]/checkin_date+checkout_date theo cấu
|                                              hình PHÒNG MỚI — xem docblock OrderController::update().
| POST /api/admin/orders/{order_code}/preview
|                                          → tính lại giá khi đổi phòng/khung giờ/khách/dịch vụ của
|                                            đơn NÀY, KHÔNG ghi DB (dry-run) — body giống phần "Đổi
|                                            khung giờ/ngày" ở trên, trả cùng khối summary/
|                                            guest_surcharge/system_discount/deposit như response
|                                            tạo/sửa đơn — xem docblock OrderController::preview().
| DELETE /api/admin/orders/{order_code}/guests/{guest_index}
|                                          → xoá CCCD 1 khách đi cùng (guest_index từ 2) — dùng khi
|                                            giảm số khách, không tự giảm guest_count của đơn.
| POST /api/admin/orders/{order_code}/unlock
|                                          → mở cổng TTLock hộ khách — CHỈ áp dụng cho đơn thuộc
|                                            chi nhánh đã đăng ký tài khoản TTLock đang hoạt động.
|                                            Admin được BỎ QUA cửa sổ giờ nhận/trả phòng (khách tự mở
|                                            qua app thì vẫn bị chặn ngoài giờ) — vẫn cập nhật
|                                            checked_in_at/checked_out_at + order_status như bình thường.
| POST /api/admin/orders/{order_code}/open-gate
|                                          → TOGGLE cờ unlock_anytime của đơn (BẬT/TẮT — gọi lại lần
|                                            nữa để khoá lại). Khi bật, CHÍNH KHÁCH HÀNG của đơn được
|                                            tự mở cổng qua app (POST /api/orders/{order_code}/unlock
|                                            hoặc /api/guest/...) vào bất kỳ lúc nào, không giới hạn
|                                            khung giờ nhận/trả phòng. Cùng logic với action
|                                            toggle_unlock_anytime ở bảng đơn hàng (Filament).
| POST /api/admin/orders/{order_code}/remaining-payment
|                                          → QR (hoặc xác nhận tiền mặt) cho phần còn lại của đơn
|                                            đặt cọc — áp dụng cho cả status="deposit" LẪN "pending"
|                                            (PayOS mới tạo luôn ở pending, không cần bước xác nhận
|                                            trung gian nào khác) — không đặt thêm gì, chỉ tất toán cọc.
| POST /api/admin/orders/{order_code}/extra
|                                          → đặt thêm dịch vụ/khách/khung giờ hộ khách trên đơn đã
|                                            paid/deposit (áp dụng cả slot lẫn daily) — trả kèm QR
|                                            cho phần còn lại (đơn deposit) hoặc phần vừa đặt thêm
|                                            (đơn paid) ngay trong response.
| POST /api/admin/orders/{order_code}/extra-charge-qr
|                                          → tạo lại QR cho khoản phát sinh đang chờ thanh toán (đơn
|                                            paid, QR cũ từ .../extra đã hết hạn).
| POST /api/admin/orders/{order_code}/retry-payment
|                                          → tạo lại QR PayOS cho đơn "failed"/"cancelled_payment",
|                                            đơn tự chuyển về "pending" — trả kèm qr_code + expired_at.
| POST /api/admin/orders/{order_code}/refund
|                                          → huỷ đơn ĐÃ thanh toán (paid/deposit) và ghi nhận ĐÃ hoàn
|                                            tiền THỦ CÔNG (cash/transfer, không qua PayOS — cổng
|                                            thanh toán không có API hoàn tiền thật). status → 'refunded',
|                                            OrderObserver tự giải phóng slot + trừ điểm + báo khách.
| POST /api/admin/orders/{order_code}/manual-checkin
| POST /api/admin/orders/{order_code}/manual-checkout
|                                          → lễ tân xác nhận nhận/trả phòng THỦ CÔNG, KHÔNG qua khoá
|                                            điện tử/mã cổng — dùng khi phòng không có TTLock hoặc
|                                            khoá lỗi. Cập nhật checked_in_at/checked_out_at +
|                                            order_status, broadcast realtime + báo Telegram y hệt
|                                            luồng mở khoá qua app.
| DELETE /api/admin/orders/{order_code}
|                                          → xoá HẲN 1 đơn (hard delete, không thể khôi phục) — dọn
|                                            luôn order_items/order_services/order_guest_cccds + file
|                                            CCCD trong storage. Không giới hạn theo status đơn.
| DELETE /api/admin/orders
|                                          → xoá NHIỀU đơn cùng lúc, body {"order_codes": [...]}.
|                                            Đơn không tồn tại/ngoài phạm vi đối tác bị bỏ qua, trả về
|                                            trong 'not_found' thay vì lỗi cả request.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/orders')->name('api.admin.orders.')->group(function () {
    Route::get('/',                       [OrderController::class, 'index'])->name('index');
    Route::post('/',                      [AdminBookingController::class, 'store'])->name('store');
    // /preview đứng TRƯỚC /{order_code} — route param sẽ nuốt luôn chuỗi 'preview' làm order_code
    // nếu định nghĩa sau, do Laravel khớp theo thứ tự khai báo (xem docblock preview() ở BookingController).
    Route::post('/preview',               [AdminBookingController::class, 'preview'])->name('preview');
    // Ẩn/hiện đơn ở trang khách /ticket-booking (không xoá đơn) — đứng TRƯỚC /{order_code} vì lý do như /preview.
    Route::post('/lookup-visibility',     [OrderController::class, 'lookupVisibility'])->name('lookup-visibility');
    Route::get('/{order_code}',            [OrderController::class, 'show'])->name('show');
    Route::get('/{order_code}/cccds',      [OrderController::class, 'cccds'])->name('cccds');
    Route::post('/{order_code}/preview',   [OrderController::class, 'preview'])->name('order-preview');
    Route::match(['put', 'post'], '/{order_code}', [OrderController::class, 'update'])->name('update');
    Route::delete('/', [OrderController::class, 'destroyBatch'])->name('destroy-batch');
    Route::delete('/{order_code}', [OrderController::class, 'destroy'])->name('destroy');
    Route::delete('/{order_code}/guests/{guest_index}', [OrderController::class, 'destroyGuestCccd'])
        ->name('guests.destroy')
        ->whereNumber('guest_index');
    Route::post('/{order_code}/unlock',            [AdminUnlockController::class, 'unlock'])->name('unlock');
    Route::post('/{order_code}/open-gate',         [AdminUnlockController::class, 'openGate'])->name('open-gate');
    Route::post('/{order_code}/retry-payment',     [OrderPaymentController::class, 'retryPayment'])->name('retry-payment');
    Route::post('/{order_code}/confirm-cash',      [OrderPaymentController::class, 'confirmCash'])->name('confirm-cash');
    Route::post('/{order_code}/remaining-payment', [OrderPaymentController::class, 'remainingPayment'])->name('remaining-payment');
    Route::post('/{order_code}/extra',             [OrderPaymentController::class, 'addExtra'])->name('extra');
    Route::post('/{order_code}/extra-charge-qr',   [OrderPaymentController::class, 'extraChargeQr'])->name('extra-charge-qr');
    Route::post('/{order_code}/refund',            [OrderPaymentController::class, 'refund'])->name('refund');
    Route::post('/{order_code}/manual-checkin',    [AdminUnlockController::class, 'manualCheckin'])->name('manual-checkin');
    Route::post('/{order_code}/manual-checkout',   [AdminUnlockController::class, 'manualCheckout'])->name('manual-checkout');
});

/*
|--------------------------------------------------------------------------
| Employee — Hồ sơ nhân viên (module chính, khớp form "Thêm mới nhân viên")
| GET    /api/admin/employees      → Danh sách (?search=&department_id=&position_id=&branch_id=&status=&page=)
| GET    /api/admin/employees/{id} → Chi tiết đầy đủ (kèm chi nhánh làm việc, phụ cấp, giảm trừ...)
| POST   /api/admin/employees      → Tạo mới (multipart/form-data — hỗ trợ upload avatar)
| POST   /api/admin/employees/{id} → Cập nhật (multipart/form-data — dùng POST thay PUT vì PHP không
|                                     parse được multipart trên method PUT/PATCH)
| DELETE /api/admin/employees/{id} → Xoá
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/employees')->name('api.admin.employees.')->group(function () {
    Route::get('/',        [EmployeeController::class, 'index'])->name('index');
    Route::get('/{id}',    [EmployeeController::class, 'show'])->name('show')->whereNumber('id');
    Route::post('/',       [EmployeeController::class, 'store'])->name('store');
    Route::post('/{id}',   [EmployeeController::class, 'update'])->name('update')->whereNumber('id');
    Route::delete('/{id}', [EmployeeController::class, 'destroy'])->name('destroy')->whereNumber('id');
});

/*
|--------------------------------------------------------------------------
| Customers — Hồ sơ khách hàng (App\Models\Customer). Khách hàng KHÔNG thuộc riêng đối tác nào
| (xem App\Models\Concerns\BelongsToPartner) nên không lọc theo partner_id như employees/rooms.
| Lúc TẠO, tự động gán categories = toàn bộ chi nhánh gốc user đang tạo quản lý (xem
| CustomerController::store()); user thường CHỈ xem/sửa được khách hàng thuộc categories mình
| quản lý HOẶC khách hàng cũ chưa có categories nào (xem visibleCustomersQuery()), super_admin
| xem hết.
| GET    /api/admin/customers      → Danh sách (?search=&fullname=&phone=&branch_id=&status=&
|                                     membership_tier_id=&page=)
| GET    /api/admin/customers/{id} → Chi tiết (kèm tỉnh/thành, hạng thành viên, khách đi cùng đã lưu)
| POST   /api/admin/customers      → Tạo mới (multipart/form-data — hỗ trợ upload CCCD 2 mặt, tự
|                                     quét QR lưu vào cccd_data nếu đọc được, giống EditCustomer ở
|                                     Filament — xem CustomerController::handleCccd())
| POST   /api/admin/customers/{id} → Cập nhật (multipart/form-data — dùng POST thay PUT vì PHP
|                                     không parse được multipart cho method PUT/PATCH thật)
| DELETE /api/admin/customers/{id} → Xoá (soft delete — giữ lại lịch sử đơn/coupon)
| POST   /api/admin/customers/{id}/assign-coupon → Gán 1 coupon có sẵn cho khách hàng
|                                     (body: coupon_id)
| POST   /api/admin/customers/{id}/assign-tier   → Gán hạng thành viên thủ công (body:
|                                     membership_tier_id) — tái dùng MembershipService::assignManually(),
|                                     ghi log đổi hạng + tự phát coupon mẫu của hạng
| POST   /api/admin/customers/{id}/branch-blocks → Khoá đặt phòng theo chi nhánh (body: branch_ids[]
|                                     HOẶC categories=slug1,slug2; mảng rỗng = mở khoá; reason tuỳ
|                                     chọn) — đặt lại danh sách trong phạm vi quyền của user. Mọi
|                                     response khách hàng có field blocked_branches[{id,name,slug,
|                                     reason,blocked_at}]; lọc danh sách ?blocked=1 / ?blocked_branch_id=
|                                     Khách bị khoá đặt phòng ở chi nhánh → tạo đơn trả 403
|                                     code CUSTOMER_BRANCH_BLOCKED (app, khách vãng lai, đặt hộ)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/customers')->name('api.admin.customers.')->group(function () {
    Route::get('/',      [AdminCustomerController::class, 'index'])->name('index');
    Route::get('/{id}',  [AdminCustomerController::class, 'show'])->name('show');
    Route::post('/',     [AdminCustomerController::class, 'store'])->name('store');
    Route::post('/{id}', [AdminCustomerController::class, 'update'])->name('update');
    Route::delete('/{id}', [AdminCustomerController::class, 'destroy'])->name('destroy');
    Route::post('/{id}/assign-coupon', [AdminCustomerController::class, 'assignCoupon'])->name('assign-coupon');
    Route::post('/{id}/assign-tier',   [AdminCustomerController::class, 'assignTier'])->name('assign-tier');
    Route::post('/{id}/branch-blocks', [AdminCustomerController::class, 'branchBlocks'])->name('branch-blocks');
});

/*
|--------------------------------------------------------------------------
| Phone blocks — Chặn SĐT đặt phòng theo chi nhánh (SĐT không cần có tài khoản khách). Cùng nghiệp vụ Filament
| "Chặn SĐT đặt phòng"; chỉ thao tác trên chi nhánh thuộc quyền user. SĐT nhận 0…/+84…/84…, lưu dạng 0xxxxxxxxx.
| Khách đặt phòng bằng SĐT bị chặn (hoặc tài khoản có SĐT đó) ở chi nhánh bị chặn → 403 CUSTOMER_BRANCH_BLOCKED.
| GET    /api/admin/phone-blocks              → Danh sách (?search=SĐT&branch_id=&categories=slug1,slug2&per_page=)
| POST   /api/admin/phone-blocks              → Thêm nhiều item (JSON): items[]{phones[], branch_ids[] | categories, reason?}
| POST   /api/admin/phone-blocks/delete-batch → Bỏ chặn: ids[] HOẶC phones[] (kèm branch_ids[] để giới hạn chi nhánh)
| POST   /api/admin/phone-blocks/{id}         → Sửa 1 dòng (category_id?, reason?)
| DELETE /api/admin/phone-blocks/{id}         → Bỏ chặn 1 dòng
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/phone-blocks')->name('api.admin.phone-blocks.')->group(function () {
    Route::get('/',              [\App\Http\Controllers\Api\Admin\PhoneBranchBlockController::class, 'index'])->name('index');
    Route::post('/',             [\App\Http\Controllers\Api\Admin\PhoneBranchBlockController::class, 'store'])->name('store');
    Route::post('/delete-batch', [\App\Http\Controllers\Api\Admin\PhoneBranchBlockController::class, 'destroyBatch'])->name('delete-batch');
    Route::post('/{id}',         [\App\Http\Controllers\Api\Admin\PhoneBranchBlockController::class, 'update'])->whereNumber('id')->name('update');
    Route::delete('/{id}',       [\App\Http\Controllers\Api\Admin\PhoneBranchBlockController::class, 'destroy'])->whereNumber('id')->name('destroy');
});

/*
|--------------------------------------------------------------------------
| Lịch ngừng nhận voucher — "Cấu hình web" (chỉ Super Admin)
|--------------------------------------------------------------------------
| GET    /api/admin/voucher-blocks            → Danh sách (?active=1&per_page=) + meta_options (nhóm voucher, thứ, mixed_mode)
| GET    /api/admin/voucher-blocks/options    → Nhóm voucher, thứ, chi nhánh chọn được (?partner_id= cho Super Admin)
| GET    /api/admin/voucher-blocks/holidays   → Ngày lễ sắp tới trong bảng giá (?partner_id=&category_ids[]=)
| POST   /api/admin/voucher-blocks            → Tạo: name, partner_id (Super Admin), category_ids[] (trống = mọi chi nhánh),
|                                               all_days, use_price_board_holidays, date_ranges[]{name?,from,to}, weekdays[1..7],
|                                               recurring_ranges[]{name?,from,to: dd/mm}, valid_from, valid_to, except_dates[],
|                                               blocked_groups[] (platform_code|membership|checkin|game|partner_code), mixed_mode (any|all)
| GET    /api/admin/voucher-blocks/{id}       → Chi tiết
| PUT    /api/admin/voucher-blocks/{id}       → Sửa (gửi field nào sửa field đó; POST cũng được)
| DELETE /api/admin/voucher-blocks/{id}       → Xoá
| Phía khách: GET /api/coupons/mine và POST /api/coupons/check nhận thêm checkin_date/checkout_date hoặc dates[] → trả
| blocked + blocked_reason (mine) / 422 kèm câu báo (check). Đặt phòng / sửa đơn có mã bị chặn → 422 ở coupon_codes.{i}.
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/voucher-blocks')->name('api.admin.voucher-blocks.')->group(function () {
    Route::get('/',         [\App\Http\Controllers\Api\Admin\VoucherBlockController::class, 'index'])->name('index');
    Route::get('/options',  [\App\Http\Controllers\Api\Admin\VoucherBlockController::class, 'options'])->name('options');
    Route::get('/holidays', [\App\Http\Controllers\Api\Admin\VoucherBlockController::class, 'holidays'])->name('holidays');
    Route::post('/',        [\App\Http\Controllers\Api\Admin\VoucherBlockController::class, 'store'])->name('store');
    Route::get('/{id}',     [\App\Http\Controllers\Api\Admin\VoucherBlockController::class, 'show'])->whereNumber('id')->name('show');
    Route::match(['put', 'post'], '/{id}', [\App\Http\Controllers\Api\Admin\VoucherBlockController::class, 'update'])->whereNumber('id')->name('update');
    Route::delete('/{id}',  [\App\Http\Controllers\Api\Admin\VoucherBlockController::class, 'destroy'])->whereNumber('id')->name('destroy');
});

/*
|--------------------------------------------------------------------------
| Cccd Declarations — Danh sách KHAI BÁO LƯU TRÚ (bảng cccd_declarations), tương ứng
| App\Filament\Resources\CccdDeclarationResource ở CMS — xem docblock
| App\Http\Controllers\Api\Admin\CccdDeclarationController. CHỈ đọc (list/detail); hệ thống KHÔNG
| tự gửi khai báo cho ASM/dịch vụ công, nhân viên vẫn khai báo thủ công bên ngoài.
| GET /api/admin/cccd-declarations      → ?tab=today|upcoming|declared|all (mặc định today)
|                                          &search=&from=&until=&per_page= — kèm tab_counts (badge
|                                          số lượng từng tab, giống CMS)
| GET /api/admin/cccd-declarations/export → xuất Excel đúng mẫu Bộ Công an, CHỈ nhóm "cần khai báo
|                                          hôm nay", đúng phạm vi đối tác đang gọi — tải file trực
|                                          tiếp (Content-Type xlsx), không phải JSON.
| GET /api/admin/cccd-declarations/{id} → chi tiết đầy đủ
| PUT|POST /api/admin/cccd-declarations/{id} → sửa thông tin (KHÔNG gồm declared_at/declared_by —
|                                          đánh dấu "đã khai báo" là hành động riêng, chưa có API).
| DELETE /api/admin/cccd-declarations/{id} → xoá vĩnh viễn — LƯU Ý mất audit trail khai báo lưu trú,
|                                          Filament CMS không có nút này, cân nhắc kỹ trước khi dùng.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/cccd-declarations')->name('api.admin.cccd-declarations.')->group(function () {
    Route::get('/', [AdminCccdDeclarationController::class, 'index'])->name('index');
    Route::get('/export', [AdminCccdDeclarationController::class, 'export'])->name('export');
    Route::get('/{id}', [AdminCccdDeclarationController::class, 'show'])->name('show')->whereNumber('id');
    Route::put('/{id}', [AdminCccdDeclarationController::class, 'update'])->name('update')->whereNumber('id');
    Route::post('/{id}', [AdminCccdDeclarationController::class, 'update'])->name('update.post')->whereNumber('id');
    Route::delete('/{id}', [AdminCccdDeclarationController::class, 'destroy'])->name('destroy')->whereNumber('id');
});

/*
|--------------------------------------------------------------------------
| Customer Companions — CCCD "khách đi cùng" đã LƯU SẴN vào hồ sơ 1 khách hàng
| (customer_companions), tái sử dụng được cho nhiều lần đặt phòng qua đêm sau này — khác với CCCD
| khách đi cùng gắn riêng theo từng đơn (guests[] ở POST /api/admin/orders).
|
| Luồng FE khi admin tạo đơn và CHỌN khách hàng có sẵn: dựa vào guest_count, hiển thị đúng
| (guest_count - 1) ô khách đi cùng — mỗi ô cho CHỌN 1 companion có sẵn ở GET .../companions, hoặc
| THÊM MỚI (quét CCCD ngay trong lúc tạo) qua POST .../companions — gửi ĐƯỢC NHIỀU companion cùng
| lúc trong 1 request (ví dụ guest_count=3 → gửi 3 companion 1 lần thay vì gọi POST 3 lần).
|
| GET    /api/admin/customers/{customer_id}/companions      → Danh sách companion đã lưu, mỗi
|                                                              companion kèm 'orders_count' = số đơn
|                                                              đã từng gắn companion này
|                                                              (order_guest_cccds.companion_id)
| POST   /api/admin/customers/{customer_id}/companions      → Thêm mới HÀNG LOẠT (multipart),
|                                                              mỗi companion CHỌN 1 trong 2 chế độ:
|                                                              - ẢNH: companions[{i}][cccd_front|
|                                                                cccd_back] — quét QR/OCR, full_name
|                                                                lấy tự động từ kết quả quét
|                                                              - NHẬP TAY: companions[{i}][full_name|
|                                                                cccd|dob|gender|address] — không có
|                                                                ảnh, full_name + cccd bắt buộc
|                                                              — transaction, 1 lỗi rollback cả batch
| POST   /api/admin/customers/{customer_id}/companions/{id} → Quét lại CCCD (không nhận full_name,
|                                                              đồng bộ với POST tạo mới) — chỉ có tác
|                                                              dụng khi gửi ĐỦ CẢ front+back
| DELETE /api/admin/customers/{customer_id}/companions/{id} → Xoá
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/customers/{customer_id}/companions')->name('api.admin.customers.companions.')->group(function () {
    Route::get('/',       [AdminCustomerCompanionController::class, 'index'])->name('index');
    Route::post('/',      [AdminCustomerCompanionController::class, 'store'])->name('store');
    Route::post('/{id}',  [AdminCustomerCompanionController::class, 'update'])->name('update')->whereNumber('id');
    Route::delete('/{id}', [AdminCustomerCompanionController::class, 'destroy'])->name('destroy')->whereNumber('id');
});

/*
|--------------------------------------------------------------------------
| Services — Dịch vụ đi kèm (additional_services) theo đối tác, GẮN THEO CHI NHÁNH (branch_ids[]):
| phòng tự có mọi dịch vụ của chi nhánh nó thuộc về — xem ServiceController/BranchServiceSync.
| service_id dùng khi tạo/sửa đơn (POST /api/admin/orders, services[].service_id) không đổi.
| GET    /api/admin/services      → ?is_active=&all=&search=&branch_id=&room_id=
| GET    /api/admin/services/{id} → chi tiết
| POST   /api/admin/services      → tạo (name, price, branch_ids[], is_active, image)
| PUT|POST /api/admin/services/{id} → sửa (POST khi gửi kèm ảnh) — branch_ids thay toàn bộ
| DELETE /api/admin/services/{id} → xoá — chặn nếu đã có trong đơn (tắt is_active thay vì xoá)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/services')->name('api.admin.services.')->group(function () {
    Route::get('/', [AdminServiceController::class, 'index'])->name('index');
    Route::post('/', [AdminServiceController::class, 'store'])->name('store');
    Route::get('/{id}', [AdminServiceController::class, 'show'])->name('show')->whereNumber('id');
    Route::put('/{id}', [AdminServiceController::class, 'update'])->name('update')->whereNumber('id');
    Route::post('/{id}', [AdminServiceController::class, 'update'])->name('update.post')->whereNumber('id');
    Route::delete('/{id}', [AdminServiceController::class, 'destroy'])->name('destroy')->whereNumber('id');
});

/*
|--------------------------------------------------------------------------
| Tags — Danh sách TIỆN ÍCH phòng (bảng `tags`, field "tags" trong ProductForm — label hiển thị
| "Tiện ích", KHÔNG phải RoomAmenity). Dùng để admin chọn tag_id khi tạo/sửa phòng
| (POST/PUT /api/admin/products, tags[]). partner_id NULL = tiện ích mẫu hệ thống (chỉ chọn);
| đối tác tự thêm tiện ích riêng — xem TagController.
| GET    /api/admin/tags      → ?search=&type=&scope=system|mine
| POST   /api/admin/tags      → thêm tiện ích riêng (name, image)
| PUT|POST /api/admin/tags/{id} → sửa (chỉ tiện ích riêng; POST khi gửi kèm ảnh)
| DELETE /api/admin/tags/{id} → xoá (chỉ tiện ích riêng) — gỡ khỏi mọi phòng đang gắn
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/tags')->name('api.admin.tags.')->group(function () {
    Route::get('/', [AdminTagController::class, 'index'])->name('index');
    Route::post('/', [AdminTagController::class, 'store'])->name('store');
    Route::put('/{id}', [AdminTagController::class, 'update'])->name('update')->whereNumber('id');
    Route::post('/{id}', [AdminTagController::class, 'update'])->name('update.post')->whereNumber('id');
    Route::delete('/{id}', [AdminTagController::class, 'destroy'])->name('destroy')->whereNumber('id');
});

/*
|--------------------------------------------------------------------------
| Time Slots — Danh sách khung giờ dùng chung (bảng `time_slots`), đã chia sẵn 4 nhóm
| Ngày/Chiều/Đêm/Qua đêm — xem TimeSlotController. Dùng làm dữ liệu nền để gán khung giờ cho
| từng phòng (POST /api/admin/products/{id}/time-slots).
| partner_id NULL = khung giờ mẫu hệ thống (đối tác chỉ chọn, không sửa/xoá); đối tác tự tạo khung
| giờ riêng. Mỗi item có is_system/editable.
| GET /api/admin/time-slots → ?type=&include_date_type=&key=&label=&scope=system|mine
| POST /api/admin/time-slots → tạo khung giờ riêng (start_time/end_time/over_night/label/type) — trùng
|                              giờ với khung giờ đã có → 422 kèm 'existing'
| PUT|PATCH /api/admin/time-slots/{id} → sửa (chỉ khung giờ riêng) — ảnh hưởng mọi phòng đang gán
| DELETE /api/admin/time-slots/{id} → xoá (chỉ khung giờ riêng) — chặn nếu còn phòng/bảng giá dùng
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/time-slots')->name('api.admin.time-slots.')->group(function () {
    Route::get('/', [AdminTimeSlotController::class, 'index'])->name('index');
    Route::post('/', [AdminTimeSlotController::class, 'store'])->name('store');
    // TẠO khung giờ ngẫu nhiên (bước đầu của luồng tạo bảng giá). POST nên không đụng '/{id}' (PUT/PATCH/DELETE).
    Route::post('/random', [AdminTimeSlotController::class, 'random'])->name('random');
    Route::put('/{id}', [AdminTimeSlotController::class, 'update'])->name('update');
    Route::patch('/{id}', [AdminTimeSlotController::class, 'update'])->name('update.patch');
    Route::delete('/{id}', [AdminTimeSlotController::class, 'destroy'])->name('destroy');
});

/*
|--------------------------------------------------------------------------
| Price Templates — BẢNG GIÁ MẪU (price_templates): bộ khung giờ + giá có sẵn để chọn khi tạo bảng
| giá. partner_id NULL = mẫu hệ thống; đối tác sửa mẫu hệ thống → tự tách bản riêng (response có
| forked_from_id). Mẫu KHÔNG ghi thẳng xuống phòng — dùng mẫu = TẠO BẢNG GIÁ (create-board), giá
| phòng đổi qua price_boards. Xem PriceTemplateController.
| GET    /api/admin/price-templates                  → ?scope=system|mine&search=&is_active=
| GET    /api/admin/price-templates/{id}             → chi tiết (kèm slots[])
| POST   /api/admin/price-templates                  → tạo (name, note, is_active, sort_order, slots[])
| PUT|PATCH /api/admin/price-templates/{id}          → sửa (slots gửi lên = thay toàn bộ)
| DELETE /api/admin/price-templates/{id}             → xoá (chỉ mẫu riêng)
| POST   /api/admin/price-templates/{id}/apply        → thêm thẳng khung giờ + giá vào phòng đã có (room_ids[], mode)
| POST   /api/admin/price-templates/{id}/create-board → tạo bảng giá từ mẫu (branch_id, product_ids[], ...)
| Tạo phòng: POST /api/admin/products kèm price_template_id → khung giờ + giá của mẫu được thêm thẳng vào phòng.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/price-templates')->name('api.admin.price-templates.')->group(function () {
    Route::get('/', [AdminPriceTemplateController::class, 'index'])->name('index');
    Route::post('/', [AdminPriceTemplateController::class, 'store'])->name('store');
    Route::get('/{id}', [AdminPriceTemplateController::class, 'show'])->name('show')->whereNumber('id');
    Route::put('/{id}', [AdminPriceTemplateController::class, 'update'])->name('update')->whereNumber('id');
    Route::patch('/{id}', [AdminPriceTemplateController::class, 'update'])->name('update.patch')->whereNumber('id');
    Route::delete('/{id}', [AdminPriceTemplateController::class, 'destroy'])->name('destroy')->whereNumber('id');
    Route::post('/{id}/apply', [AdminPriceTemplateController::class, 'apply'])->name('apply')->whereNumber('id');
    Route::post('/{id}/create-board', [AdminPriceTemplateController::class, 'createBoard'])->name('create-board')->whereNumber('id');
});

/*
|--------------------------------------------------------------------------
| Price Boards — BẢNG GIÁ của đối tác (price_boards): mỗi bảng thuộc 1 đối tác + 1 chi nhánh, có thể
| có khoảng ngày hiệu lực, ghi đè giá các phòng đã chọn rồi tự khôi phục khi hết hạn. Cùng logic với
| trang Filament "Bảng giá" (PriceBoardSyncService). Super_admin gửi X-Partner-Id. Xem PriceBoardController.
| GET    /api/admin/price-boards            → ?branch_id=&search=&is_active=&status=active|pending|expired|inactive
| GET    /api/admin/price-boards/{id}       → chi tiết (kèm phòng + giá từng khung giờ)
| POST   /api/admin/price-boards            → tạo (name, branch_id, start_date, end_date, pricing_mode, items[]|product_ids[])
| PUT|PATCH /api/admin/price-boards/{id}    → sửa (items/product_ids gửi lên = thay toàn bộ phòng của bảng)
| DELETE /api/admin/price-boards/{id}       → xoá, phòng được tính lại giá
| POST   /api/admin/price-boards/{id}/apply → áp ngay xuống phòng, bất kể ngày hiệu lực
| GET    /api/admin/price-boards/options?branch_id=&room_style=&kind=all|board|template → nguồn giá chung (bảng giá + bảng giá mẫu) khi tạo / sửa phòng
| GET    /api/admin/price-boards?kind=template → danh sách bảng giá MẪU (cùng dữ liệu với GET /api/admin/price-templates, API cũ giữ nguyên)
|        (POST|PUT /api/admin/products kèm price_board_id [+ price_board_sheet_id])
| v2: GET /{id}/rooms · POST /preview · POST /{id}/duplicate · GET /presets · GET /presets/{code} ·
|     POST /presets/{code}/use — body v2 = scope (rooms|branches|partner) + sheets[]; priority / days_of_week
|     chỉ khi config('price_boards.phase2'). Tài liệu: docs/api/API_BangGia_v2.docx
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/price-boards')->name('api.admin.price-boards.')->group(function () {
    Route::get('/', [AdminPriceBoardController::class, 'index'])->name('index');
    Route::post('/', [AdminPriceBoardController::class, 'store'])->name('store');
    // Đăng ký TRƯỚC '/{id}' (đã whereNumber nên không nuốt các đường dẫn chữ này).
    Route::post('/preview', [AdminPriceBoardController::class, 'preview'])->name('preview');
    Route::get('/options', [AdminPriceBoardController::class, 'roomOptions'])->name('options');
    Route::get('/presets', [AdminPriceBoardController::class, 'presets'])->name('presets');
    Route::get('/presets/{code}', [AdminPriceBoardController::class, 'presetShow'])->name('presets.show');
    Route::post('/presets/{code}/use', [AdminPriceBoardController::class, 'presetUse'])->name('presets.use');
    Route::get('/{id}', [AdminPriceBoardController::class, 'show'])->name('show')->whereNumber('id');
    Route::put('/{id}', [AdminPriceBoardController::class, 'update'])->name('update')->whereNumber('id');
    Route::patch('/{id}', [AdminPriceBoardController::class, 'update'])->name('update.patch')->whereNumber('id');
    Route::delete('/{id}', [AdminPriceBoardController::class, 'destroy'])->name('destroy')->whereNumber('id');
    Route::post('/{id}/apply', [AdminPriceBoardController::class, 'apply'])->name('apply')->whereNumber('id');
    Route::get('/{id}/rooms', [AdminPriceBoardController::class, 'rooms'])->name('rooms')->whereNumber('id');
    Route::post('/{id}/duplicate', [AdminPriceBoardController::class, 'duplicate'])->name('duplicate')->whereNumber('id');
});

/*
|--------------------------------------------------------------------------
| Danh mục NGÀY LỄ, TẾT (ngoài bảng giá) — khai báo 1 lần rồi thêm vào bảng giá / bộ giá bằng holiday_prices[].holiday_id.
| GET /api/admin/holidays · GET|PUT|PATCH|DELETE /api/admin/holidays/{id} · POST /api/admin/holidays
| Chi tiết: App\Http\Controllers\Api\Admin\HolidayController. Ngày lễ dùng chung (shared) chỉ super_admin sửa.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/holidays')->name('api.admin.holidays.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Api\Admin\HolidayController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\Api\Admin\HolidayController::class, 'store'])->name('store');
    Route::get('/{id}', [\App\Http\Controllers\Api\Admin\HolidayController::class, 'show'])->name('show')->whereNumber('id');
    Route::put('/{id}', [\App\Http\Controllers\Api\Admin\HolidayController::class, 'update'])->name('update')->whereNumber('id');
    Route::patch('/{id}', [\App\Http\Controllers\Api\Admin\HolidayController::class, 'update'])->name('update.patch')->whereNumber('id');
    Route::delete('/{id}', [\App\Http\Controllers\Api\Admin\HolidayController::class, 'destroy'])->name('destroy')->whereNumber('id');
});

/*
|--------------------------------------------------------------------------
| Sample Data — "Tạo dữ liệu mẫu" cho đối tác: tạo đồng bộ tiện ích, dịch vụ của chi nhánh, phòng theo
| khung giờ đã có giá + điều kiện giảm giá (đặt được ngay) và 1 bảng giá của chi nhánh. Không có xoá:
| dữ liệu sinh ra là của đối tác, họ sửa/xoá từng mục như dữ liệu thật. Bắt buộc có đối tác + chi
| nhánh; super_admin thao tác hộ thì gửi X-Partner-Id. Xem SampleDataController.
| GET    /api/admin/sample-data → đủ điều kiện chưa, chi nhánh, số lượng mặc định, chi nhánh đã có phòng
| POST   /api/admin/sample-data → tạo (branch_id, time_slots, tags, services, rooms)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/sample-data')->name('api.admin.sample-data.')->group(function () {
    Route::get('/', [AdminSampleDataController::class, 'show'])->name('show');
    Route::post('/', [AdminSampleDataController::class, 'store'])->name('store');
});

/*
|--------------------------------------------------------------------------
| Promotions — Quản lý ƯU ĐÃI (bảng `promotions`, module Promotion), CRUD đầy đủ — xem docblock
| App\Http\Controllers\Api\Admin\PromotionController. Khác với GET/POST/DELETE
| /api/admin/rooms/{id}/promotions (RoomPromotionController — chỉ gán/gỡ ưu đãi CÓ SẴN cho khung
| giờ của 1 phòng, không tạo/sửa/xoá bản ghi Promotion).
| GET    /api/admin/promotions      → ?search=&type=&is_active=&category_id=&categories[]=&per_page=
| GET    /api/admin/promotions/{id} → chi tiết
| POST   /api/admin/promotions      → tạo (categories[] bắt buộc, kèm ảnh thì multipart/form-data)
| PUT|POST /api/admin/promotions/{id} → sửa (POST khi cần gửi kèm ảnh)
| DELETE /api/admin/promotions/{id} → xoá — chặn nếu còn gán cho khung giờ phòng nào
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/promotions')->name('api.admin.promotions.')->group(function () {
    Route::get('/', [AdminPromotionController::class, 'index'])->name('index');
    Route::get('/{id}', [AdminPromotionController::class, 'show'])->name('show');
    Route::post('/', [AdminPromotionController::class, 'store'])->name('store');
    Route::put('/{id}', [AdminPromotionController::class, 'update'])->name('update');
    Route::post('/{id}', [AdminPromotionController::class, 'update'])->name('update.post');
    Route::delete('/{id}', [AdminPromotionController::class, 'destroy'])->name('destroy');
});

/*
|--------------------------------------------------------------------------
| Events — Quản lý SỰ KIỆN (bảng `events`, App\Models\Event) — ảnh + toggle on/off, nội dung dùng
| chung không scope theo đối tác. Xem docblock Api\Admin\EventController. Bản public
| (is_active=true) ở GET /api/v1/events.
| GET    /api/admin/events         → ?search=&is_active=&per_page=
| GET    /api/admin/events/{id}    → chi tiết
| POST   /api/admin/events         → tạo (multipart/form-data, image bắt buộc)
| PUT|POST /api/admin/events/{id}  → sửa (POST khi cần gửi kèm ảnh)
| POST   /api/admin/events/{id}/toggle → bật/tắt nhanh is_active
| DELETE /api/admin/events/{id}    → xoá (kèm xoá file ảnh)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/events')->name('api.admin.events.')->group(function () {
    Route::get('/', [AdminEventController::class, 'index'])->name('index');
    Route::get('/{id}', [AdminEventController::class, 'show'])->name('show');
    Route::post('/', [AdminEventController::class, 'store'])->name('store');
    Route::put('/{id}', [AdminEventController::class, 'update'])->name('update');
    Route::post('/{id}', [AdminEventController::class, 'update'])->name('update.post');
    Route::post('/{id}/toggle', [AdminEventController::class, 'toggle'])->name('toggle');
    Route::delete('/{id}', [AdminEventController::class, 'destroy'])->name('destroy');
});

/*
|--------------------------------------------------------------------------
| Coupons — Quản lý MÃ KHUYẾN MÃI (bảng `coupons`, model Modules\Promotion\App\Models\Coupon), CRUD
| đầy đủ — xem docblock App\Http\Controllers\Api\Admin\CouponController. 'validity_days' chỉ có tác
| dụng khi coupon này được gắn làm MẪU cho 1 hạng thành viên (xem admin/membership-tiers bên dưới).
| GET    /api/admin/coupons      → ?search=&type=&apply_type=&is_active=&customer_id=&categories=&per_page=
| GET    /api/admin/coupons/{id} → chi tiết
| POST   /api/admin/coupons      → tạo
| PUT|POST /api/admin/coupons/{id} → sửa
| DELETE /api/admin/coupons/{id} → xoá — chặn nếu đang là mẫu của hạng thành viên hoặc đã có bản
|                                   sao cá nhân được cấp ra
|--------------------------------------------------------------------------
*/
/*
|--------------------------------------------------------------------------
| Mini game thẻ cào — cấu hình & thống kê (Super Admin), xem ScratchCardAdminController
| GET|PUT /api/admin/games/scratch-card/settings · GET|POST|PUT|DELETE .../prizes · GET .../stats · GET .../winners (+ /export .xlsx)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/games/scratch-card')->name('api.admin.games.scratch-card.')->group(function () {
    Route::get('settings', [ScratchCardAdminController::class, 'showSettings'])->name('settings.show');
    Route::match(['put', 'patch'], 'settings', [ScratchCardAdminController::class, 'updateSettings'])->name('settings.update');
    Route::get('prizes', [ScratchCardAdminController::class, 'prizes'])->name('prizes.index');
    Route::post('prizes', [ScratchCardAdminController::class, 'storePrize'])->name('prizes.store');
    Route::put('prizes/{id}', [ScratchCardAdminController::class, 'updatePrize'])->whereNumber('id')->name('prizes.update');
    Route::delete('prizes/{id}', [ScratchCardAdminController::class, 'destroyPrize'])->whereNumber('id')->name('prizes.destroy');
    Route::get('stats', [ScratchCardAdminController::class, 'stats'])->name('stats');
    Route::get('winners', [ScratchCardAdminController::class, 'winners'])->name('winners');
    Route::get('winners/export', [ScratchCardAdminController::class, 'exportWinners'])->name('winners.export');
});

/*
|--------------------------------------------------------------------------
| Mini game sưu tầm mảnh ghép — chiến dịch (Super Admin), xem CollectionAdminController
| GET|POST /api/admin/games/collections · GET|PUT|POST|DELETE .../{id} · PUT|POST .../{id}/pieces · GET .../{id}/stats
| (POST ở {id} và {id}/pieces là bản multipart để gửi file ảnh — PHP không đọc được multipart của PUT)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/games/collections')->name('api.admin.games.collections.')->group(function () {
    Route::get('/', [CollectionAdminController::class, 'index'])->name('index');
    Route::post('/', [CollectionAdminController::class, 'store'])->name('store');
    Route::get('{id}', [CollectionAdminController::class, 'show'])->whereNumber('id')->name('show');
    Route::match(['put', 'post'], '{id}', [CollectionAdminController::class, 'update'])->whereNumber('id')->name('update');
    Route::delete('{id}', [CollectionAdminController::class, 'destroy'])->whereNumber('id')->name('destroy');
    Route::match(['put', 'post'], '{id}/pieces', [CollectionAdminController::class, 'syncPieces'])->whereNumber('id')->name('pieces');
    Route::get('{id}/stats', [CollectionAdminController::class, 'stats'])->whereNumber('id')->name('stats');
});

/*
|--------------------------------------------------------------------------
| Mini game giới thiệu bạn bè — cấu hình & soát gian lận (Super Admin), xem ReferralAdminController
| GET|PUT /api/admin/games/referral/settings · GET .../referrals?status=&search= · POST .../referrals/{id}/invalidate
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/games/referral')->name('api.admin.games.referral.')->group(function () {
    Route::get('settings', [ReferralAdminController::class, 'showSettings'])->name('settings.show');
    Route::match(['put', 'patch'], 'settings', [ReferralAdminController::class, 'updateSettings'])->name('settings.update');
    Route::get('referrals', [ReferralAdminController::class, 'index'])->name('referrals.index');
    Route::post('referrals/{id}/invalidate', [ReferralAdminController::class, 'invalidate'])->whereNumber('id')->name('referrals.invalidate');
});

/*
|--------------------------------------------------------------------------
| Mini game Tiến lên miền Nam — cấu hình & xem ván (Super Admin), xem TienLenAdminController
| GET|PUT /api/admin/games/tien-len/settings · GET .../matches?status=&mode=&customer_id=&search=&from=&to= · GET .../matches/{id} · GET .../stats
| GET .../rooms?status=&search= (phòng nhiều người)
| GET|POST .../card-decks · GET|POST|PUT|DELETE .../card-decks/{id} · POST .../card-decks/{id}/default (bộ bài)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/games/tien-len')->name('api.admin.games.tien-len.')->group(function () {
    Route::get('settings', [TienLenAdminController::class, 'showSettings'])->name('settings.show');
    Route::match(['put', 'patch'], 'settings', [TienLenAdminController::class, 'updateSettings'])->name('settings.update');
    Route::get('matches', [TienLenAdminController::class, 'matches'])->name('matches.index');
    Route::get('matches/{id}', [TienLenAdminController::class, 'show'])->name('matches.show');
    Route::get('stats', [TienLenAdminController::class, 'stats'])->name('stats');
    Route::get('rooms', [TienLenAdminController::class, 'rooms'])->name('rooms.index');

    // Bộ bài — xem TienLenCardDeckAdminController (sửa có file thì gửi POST multipart)
    Route::get('card-decks', [TienLenCardDeckAdminController::class, 'index'])->name('card-decks.index');
    Route::post('card-decks', [TienLenCardDeckAdminController::class, 'store'])->name('card-decks.store');
    Route::get('card-decks/{id}', [TienLenCardDeckAdminController::class, 'show'])->whereNumber('id')->name('card-decks.show');
    Route::match(['post', 'put', 'patch'], 'card-decks/{id}', [TienLenCardDeckAdminController::class, 'update'])->whereNumber('id')->name('card-decks.update');
    Route::post('card-decks/{id}/default', [TienLenCardDeckAdminController::class, 'makeDefault'])->whereNumber('id')->name('card-decks.default');
    Route::delete('card-decks/{id}', [TienLenCardDeckAdminController::class, 'destroy'])->whereNumber('id')->name('card-decks.destroy');
});

/*
|--------------------------------------------------------------------------
| Mini game Tiến lên + Caro — bộ âm thanh, bộ sticker, cấu hình chat (Super Admin)
| Xem GameSoundPackAdminController, GameStickerAdminController, GameChatSettingAdminController (sửa có file thì gửi POST multipart)
| GET|POST .../sound-packs?game= · GET .../sound-packs/events · GET|POST|PUT|DELETE .../sound-packs/{id} · POST .../sound-packs/{id}/default
| GET|POST .../sticker-packs?game= · GET|POST|PUT|DELETE .../sticker-packs/{id} · PUT .../{id}/stickers/order · DELETE .../{id}/stickers/{sid}
| GET .../chat-settings · PUT .../chat-settings/{game}
| GET|PUT .../voice-settings (máy chủ TURN / STUN cho gọi thoại, ưu tiên hơn .env)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/games')->name('api.admin.games.')->group(function () {
    Route::get('sound-packs', [GameSoundPackAdminController::class, 'index'])->name('sound-packs.index');
    Route::get('sound-packs/events', [GameSoundPackAdminController::class, 'events'])->name('sound-packs.events');
    Route::post('sound-packs', [GameSoundPackAdminController::class, 'store'])->name('sound-packs.store');
    Route::get('sound-packs/{id}', [GameSoundPackAdminController::class, 'show'])->whereNumber('id')->name('sound-packs.show');
    Route::match(['post', 'put', 'patch'], 'sound-packs/{id}', [GameSoundPackAdminController::class, 'update'])->whereNumber('id')->name('sound-packs.update');
    Route::post('sound-packs/{id}/default', [GameSoundPackAdminController::class, 'makeDefault'])->whereNumber('id')->name('sound-packs.default');
    Route::delete('sound-packs/{id}', [GameSoundPackAdminController::class, 'destroy'])->whereNumber('id')->name('sound-packs.destroy');

    Route::get('sticker-packs', [GameStickerAdminController::class, 'index'])->name('sticker-packs.index');
    Route::post('sticker-packs', [GameStickerAdminController::class, 'store'])->name('sticker-packs.store');
    Route::get('sticker-packs/{id}', [GameStickerAdminController::class, 'show'])->whereNumber('id')->name('sticker-packs.show');
    Route::match(['post', 'put', 'patch'], 'sticker-packs/{id}', [GameStickerAdminController::class, 'update'])->whereNumber('id')->name('sticker-packs.update');
    Route::put('sticker-packs/{id}/stickers/order', [GameStickerAdminController::class, 'reorder'])->whereNumber('id')->name('sticker-packs.reorder');
    Route::delete('sticker-packs/{id}/stickers/{stickerId}', [GameStickerAdminController::class, 'destroySticker'])->whereNumber(['id', 'stickerId'])->name('sticker-packs.stickers.destroy');
    Route::delete('sticker-packs/{id}', [GameStickerAdminController::class, 'destroy'])->whereNumber('id')->name('sticker-packs.destroy');

    Route::get('chat-settings', [GameChatSettingAdminController::class, 'index'])->name('chat-settings.index');
    Route::match(['put', 'patch'], 'chat-settings/{game}', [GameChatSettingAdminController::class, 'update'])->name('chat-settings.update');

    Route::get('voice-settings', [GameVoiceSettingAdminController::class, 'show'])->name('voice-settings.show');
    Route::match(['put', 'patch'], 'voice-settings', [GameVoiceSettingAdminController::class, 'update'])->name('voice-settings.update');
});

/*
|--------------------------------------------------------------------------
| Điểm game — danh mục quà đổi voucher, lịch sử, cộng/trừ tay (Super Admin), xem GamePointAdminController
| GET|POST .../rewards · PUT|DELETE .../rewards/{id} · GET .../transactions · GET .../customers/{id} · POST .../adjust
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/games/points')->name('api.admin.games.points.')->group(function () {
    Route::get('rewards', [GamePointAdminController::class, 'rewards'])->name('rewards.index');
    Route::post('rewards', [GamePointAdminController::class, 'storeReward'])->name('rewards.store');
    Route::put('rewards/{id}', [GamePointAdminController::class, 'updateReward'])->whereNumber('id')->name('rewards.update');
    Route::delete('rewards/{id}', [GamePointAdminController::class, 'destroyReward'])->whereNumber('id')->name('rewards.destroy');
    Route::get('transactions', [GamePointAdminController::class, 'transactions'])->name('transactions');
    Route::get('customers/{id}', [GamePointAdminController::class, 'customer'])->name('customers.show');
    Route::post('adjust', [GamePointAdminController::class, 'adjust'])->name('adjust');
});

/*
|--------------------------------------------------------------------------
| Công cụ thử mini game (trang /game-tester) — 404 nếu đang tắt ở CMS (Thử mini game), chỉ Super Admin. Xem GameTesterController.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/games/dev')->name('api.admin.games.dev.')->group(function () {
    Route::get('context', [GameTesterController::class, 'context'])->name('context');
    Route::post('seed', [GameTesterController::class, 'seed'])->name('seed');
    Route::post('reset', [GameTesterController::class, 'reset'])->name('reset');
    Route::post('customers', [GameTesterController::class, 'createCustomer'])->name('customers.store');
    Route::post('customers/{id}/token', [GameTesterController::class, 'customerToken'])->name('customers.token');
    Route::get('customers/{id}/orders', [GameTesterController::class, 'customerOrders'])->name('customers.orders');
    Route::post('orders', [GameTesterController::class, 'createOrder'])->name('orders.store');
    Route::post('orders/{id}/complete', [GameTesterController::class, 'completeOrder'])->whereNumber('id')->name('orders.complete');
    Route::post('orders/{id}/refund', [GameTesterController::class, 'refundOrder'])->whereNumber('id')->name('orders.refund');
});

/*
|--------------------------------------------------------------------------
| Duyệt trước khi đăng (đối tác gửi 365home duyệt: bảng giá mới / sửa bảng giá, đăng phòng mới, sửa phòng) — xem ApprovalController, App\Services\ApprovalService
| GET  /api/admin/approvals ?status=&kind=&partner_id=&search=&per_page= → danh sách (đối tác thấy của mình, Super Admin thấy tất cả)
| GET  /api/admin/approvals/summary → số yêu cầu theo trạng thái
| GET  /api/admin/approvals/{id} → chi tiết + thay đổi cũ → mới
| POST /api/admin/approvals/{id}/approve (Super Admin; note?) · /reject (Super Admin; reason) · /cancel (rút lại) · /resubmit (gửi lại)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/approvals')->name('api.admin.approvals.')->group(function () {
    Route::get('/', [ApprovalController::class, 'index'])->name('index');
    Route::get('summary', [ApprovalController::class, 'summary'])->name('summary');
    Route::get('{id}', [ApprovalController::class, 'show'])->whereNumber('id')->name('show');
    Route::post('{id}/approve', [ApprovalController::class, 'approve'])->whereNumber('id')->name('approve');
    Route::post('{id}/reject', [ApprovalController::class, 'reject'])->whereNumber('id')->name('reject');
    Route::post('{id}/cancel', [ApprovalController::class, 'cancel'])->whereNumber('id')->name('cancel');
    Route::post('{id}/resubmit', [ApprovalController::class, 'resubmit'])->whereNumber('id')->name('resubmit');
});

Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/coupons')->name('api.admin.coupons.')->group(function () {
    Route::get('/', [AdminCouponController::class, 'index'])->name('index');
    Route::post('/', [AdminCouponController::class, 'store'])->name('store');

    // Phạm vi đối tác / chi nhánh cho voucher hệ thống tự tặng (checkin, minigame) — xem App\Support\VoucherScope.
    // Phải đứng TRƯỚC /{id} bên dưới, nếu không "scope-settings" sẽ bị khớp nhầm thành {id}.
    Route::get('scope-settings', [VoucherScopeSettingsController::class, 'show'])->name('scope-settings.show');
    Route::match(['put', 'patch'], 'scope-settings', [VoucherScopeSettingsController::class, 'update'])->name('scope-settings.update');

    Route::get('/{id}', [AdminCouponController::class, 'show'])->name('show');
    Route::put('/{id}', [AdminCouponController::class, 'update'])->name('update');
    Route::post('/{id}', [AdminCouponController::class, 'update'])->name('update.post');
    Route::delete('/{id}', [AdminCouponController::class, 'destroy'])->name('destroy');
});

/*
|--------------------------------------------------------------------------
| Ratings — Xem/PHẢN HỒI/XOÁ đánh giá phòng của khách (bảng `room_ratings`, model
| App\Models\RoomRating). Admin không TẠO/SỬA nội dung đánh giá của khách, chỉ xem + trả lời + xoá
| (vd spam, ngôn từ không phù hợp). Khách xem được phản hồi qua GET /api/rooms/{id}/ratings (field
| 'admin_reply'/'replied_at').
| GET    /api/admin/ratings            → ?room_id=&room_slug=&categories=slug1,slug2&star=1-5&
|                                          has_reply=0|1&search=&per_page= (room_slug lọc theo slug
|                                          phòng; categories lọc theo slug chi nhánh, chọn nhiều
|                                          bằng dấu phẩy)
| GET    /api/admin/ratings/{id}       → chi tiết 1 đánh giá
| POST   /api/admin/ratings/{id}/reply → phản hồi (body: reply) — gọi lại = sửa phản hồi cũ
| DELETE /api/admin/ratings/{id}/reply → gỡ phản hồi (không xoá đánh giá của khách)
| DELETE /api/admin/ratings/{id}/images/{mediaId} → gỡ 1 ảnh khỏi đánh giá (giữ đánh giá)
| DELETE /api/admin/ratings/{id}       → xoá hẳn đánh giá — tự tính lại rating_score của phòng
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/ratings')->name('api.admin.ratings.')->group(function () {
    Route::get('/', [AdminRatingController::class, 'index'])->name('index');
    Route::get('/{id}', [AdminRatingController::class, 'show'])->name('show');
    Route::post('/{id}/reply', [AdminRatingController::class, 'reply'])->name('reply');
    Route::delete('/{id}/reply', [AdminRatingController::class, 'deleteReply'])->name('reply.destroy');
    Route::delete('/{id}/images/{mediaId}', [AdminRatingController::class, 'deleteImage'])->name('images.destroy');
    Route::delete('/{id}', [AdminRatingController::class, 'destroy'])->name('destroy');
});

/*
|--------------------------------------------------------------------------
| Membership Tiers — Quản lý HẠNG THÀNH VIÊN (bảng `membership_tiers`) — xem docblock
| App\Http\Controllers\Api\Admin\MembershipTierController. Dùng chung toàn hệ thống, không thuộc
| riêng đối tác nào.
| GET    /api/admin/membership-tiers      → ?search=&is_active=&per_page= (per_page=0: lấy hết,
|                                            không phân trang, dùng cho dropdown)
| GET    /api/admin/membership-tiers/{id} → chi tiết, kèm voucher_templates[] (nguồn 'auto') +
|                                            manual_coupon_ids[]/manual_coupons[] (nguồn 'manual')
| POST   /api/admin/membership-tiers      → tạo (voucher_templates[]/coupon_ids[] tuỳ chọn — cấu
|                                            hình voucher ngay lúc tạo)
| PUT|POST /api/admin/membership-tiers/{id} → sửa. Truyền voucher_templates[] sẽ THAY THẾ toàn bộ
|                                            danh sách voucher CHÍNH THỨC cũ (nguồn 'auto'); truyền
|                                            coupon_ids[] sẽ THAY THẾ toàn bộ danh sách mã gắn tay cũ
|                                            (nguồn 'manual') — 2 danh sách ĐỘC LẬP, không đè lẫn
|                                            nhau. Không truyền field nào = giữ nguyên khu vực đó.
| POST   /api/admin/membership-tiers/{id}/sync-vouchers → cấp bù voucher (nguồn 'auto') cho khách
|                                            đang giữ hạng nhưng thiếu so với cấu hình hiện tại
| DELETE /api/admin/membership-tiers/{id} → xoá — chặn nếu còn khách hàng đang giữ hạng này
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/membership-tiers')->name('api.admin.membership-tiers.')->group(function () {
    Route::get('/', [AdminMembershipTierController::class, 'index'])->name('index');
    Route::get('/{id}', [AdminMembershipTierController::class, 'show'])->name('show');
    Route::post('/', [AdminMembershipTierController::class, 'store'])->name('store');
    Route::put('/{id}', [AdminMembershipTierController::class, 'update'])->name('update');
    Route::post('/{id}', [AdminMembershipTierController::class, 'update'])->name('update.post');
    Route::post('/{id}/sync-vouchers', [AdminMembershipTierController::class, 'syncVouchers'])->name('sync-vouchers');
    Route::delete('/{id}', [AdminMembershipTierController::class, 'destroy'])->name('destroy');
});

/*
|--------------------------------------------------------------------------
| Room Types — Danh mục PHÒNG dùng chung cho mọi đối tác (bảng `room_types`, vd "Theo giờ",
| "Theo ngày"...), KHÔNG phải chi nhánh/khu vực (đó là `categories`, xem admin/branches). Dùng làm
| dữ liệu nền cho dropdown room_type_id khi tạo/sửa phòng và lọc GET /api/admin/products.
| GET    /api/admin/room-types      → ?is_active= (mặc định trả tất cả, kể cả đang tắt)
| GET    /api/admin/room-types/{id} → chi tiết
| POST   /api/admin/room-types      → tạo (slug bắt buộc, duy nhất)
| PUT|PATCH /api/admin/room-types/{id} → sửa
| DELETE /api/admin/room-types/{id} → xoá — chặn nếu còn phòng nào gán danh mục này (products.room_type_id)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/room-types')->name('api.admin.room-types.')->group(function () {
    Route::get('/', [AdminRoomTypeController::class, 'index'])->name('index');
    Route::get('/{id}', [AdminRoomTypeController::class, 'show'])->name('show');
    Route::post('/', [AdminRoomTypeController::class, 'store'])->name('store');
    Route::put('/{id}', [AdminRoomTypeController::class, 'update'])->name('update');
    Route::patch('/{id}', [AdminRoomTypeController::class, 'update'])->name('update.patch');
    Route::delete('/{id}', [AdminRoomTypeController::class, 'destroy'])->name('destroy');
});

/*
|--------------------------------------------------------------------------
| Products — Quản lý PHÒNG (bảng `products`) — xem docblock App\Http\Controllers\Api\Admin\ProductController.
| GET    /api/admin/products                     → ?category_id=&search=&status=&per_page= (ảnh
|                                                    chính, tên, chi nhánh, trạng thái)
| GET    /api/admin/products/{id}                → chi tiết đầy đủ
| POST   /api/admin/products                     → tạo (multipart/form-data — ảnh chính bắt buộc)
| PUT|POST /api/admin/products/{id}               → sửa (POST khi cần gửi kèm ảnh)
| DELETE /api/admin/products/{id}                → xoá — chặn nếu còn đơn đặt phòng gắn vào
| POST   /api/admin/products/discount-settings   → thiết lập full_booking_discount/
|                                                    bulk_discount_rules/room_config cho 1 hoặc
|                                                    nhiều phòng cùng lúc (body: room_ids[])
| GET    /api/admin/products/{id}/time-slots     → danh sách khung giờ đã gán cho phòng
|                                                    (room_time_slots: room_id, timeslot_id, price,
|                                                    over_night)
| POST   /api/admin/products/{id}/time-slots     → thêm/cập nhật khung giờ cho phòng (body: slots[])
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/products')->name('api.admin.products.')->group(function () {
    Route::get('/',                  [AdminProductController::class, 'index'])->name('index');
    // Đăng ký TRƯỚC route '/{id}' — 'discount-settings' sẽ bị route '/{id}' (không giới hạn định
    // dạng, khớp mọi chuỗi vì khoá chính Product là ULID) nuốt mất nếu đứng sau.
    Route::post('/discount-settings', [AdminProductController::class, 'discountSettings'])->name('discount-settings');
    Route::post('/',                 [AdminProductController::class, 'store'])->name('store');
    Route::get('/{id}',              [AdminProductController::class, 'show'])->name('show');
    Route::put('/{id}',              [AdminProductController::class, 'update'])->name('update');
    Route::post('/{id}',             [AdminProductController::class, 'update'])->name('update.multipart');
    Route::delete('/{id}',           [AdminProductController::class, 'destroy'])->name('destroy');

    Route::get('/{id}/time-slots',   [AdminRoomTimeSlotController::class, 'index'])->name('time-slots.index');
    Route::post('/{id}/time-slots',  [AdminRoomTimeSlotController::class, 'store'])->name('time-slots.store');
});

/*
|--------------------------------------------------------------------------
| CCCD — Quét độc lập 1 cặp ảnh CCCD (không gắn vào đơn/khách hàng nào), dùng cho FE hiển thị
| preview thông tin từng khách TRƯỚC khi submit đơn — đặc biệt hữu ích khi khung giờ qua đêm có
| guest_count > 1 (gọi lặp lại đúng guest_count lần, mỗi lần kèm guest_index để map đúng ô đang
| nhập) — xem docblock CccdController::scan(). Quét lỗi vẫn trả 200 (scanned=false, data=null) để
| admin/lễ tân tự nhập tay, không chặn luồng.
| POST /api/admin/cccd/scan → body multipart {front, back, guest_index?}
| POST /api/admin/cccd/scan-qr → body multipart {cccd_qr_image, checkin_date?, guest_index?} — bản
|   1 ảnh mặt có mã QR (tuỳ chọn, không lưu ảnh), xem docblock CccdController::scanQr().
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/cccd')->name('api.admin.cccd.')->group(function () {
    Route::post('/scan', [AdminCccdController::class, 'scan'])->name('scan');
    Route::post('/scan-qr', [AdminCccdController::class, 'scanQr'])->name('scan-qr')->middleware('throttle:cccd-scan-admin');
});

/*
|--------------------------------------------------------------------------
| Warehouse — Quản lý kho (Modules/Warehouse) — CRUD đầy đủ cho danh mục vật tư/NCC/nhóm/đvt và
| phiếu nhập/xuất/kiểm kê. Xem docblock từng Controller để biết chi tiết field & quy tắc nghiệp vụ
| (chặn xuất vượt tồn, tồn kho tự cộng/trừ theo phiếu...).
|
| GET    /api/admin/warehouse/scan              → ?code=<mã quét được>&branch_id= — tra 1 vật tư
|                                                   theo mã QR/mã vạch đọc được (so khớp cột "sku"),
|                                                   CHỈ TRA CỨU không tự thêm vào phiếu nào — xem
|                                                   docblock WarehouseItemController::scan().
| GET    /api/admin/warehouse/categories       → ?all=1  |  POST/PUT/DELETE
| GET    /api/admin/warehouse/units             → ?all=1  |  POST/PUT/DELETE
| GET    /api/admin/warehouse/items             → ?search=&category_id=&unit_id=&low_stock=1&all=&per_page=
|                                                   GET/{id} (kèm qr_code_base64)  |  POST/PUT/DELETE
| GET    /api/admin/warehouse/items/{id}/qrcode      → PNG mã QR encode "sku" (Content-Type: image/png)
| GET    /api/admin/warehouse/items/{id}/movements   → ?per_page= — lịch sử biến động tồn kho (nhập/
|                                                        xuất/hoàn trả/kiểm kê/điều chỉnh), mới nhất trước
| GET    /api/admin/warehouse/stock-ins         → ?search=&per_page=  |  GET/{id}  |  POST/PUT/DELETE
| GET    /api/admin/warehouse/stock-outs        → ?search=&reason=&room_id=&per_page=  |  GET/{id}  |  POST/PUT/DELETE
| GET    /api/admin/warehouse/stock-returns     → ?search=&room_id=&per_page=  |  GET/{id}  |  POST/PUT/DELETE
|                                                   (hoàn trả hàng khách không dùng về kho — mỗi dòng
|                                                   nên truyền warehouse_stock_out_item_id để hệ
|                                                   thống tự chặn hoàn vượt số đã xuất)
| GET    /api/admin/warehouse/stock-checks      → ?search=&per_page=  |  GET/{id}  |  POST/PUT/DELETE
|
| Vật tư dùng chung chi nhánh: items index/scan/show trả thêm shared_branches + branch_ids; POST/PUT items nhận
| shared_branch_ids[] (các chi nhánh khác cùng đối tác dùng chung tồn kho; [] = bỏ dùng chung). ?branch_id= lọc gồm cả
| vật tư được dùng chung cho chi nhánh đó.
|
| ── Đơn đặt phòng ↔ kho (Modules\Warehouse\App\Services\OrderStockService) ──
| GET    /api/admin/warehouse/kits/options      → types, branches, rooms, services, skus cho form bộ vật tư
| GET    /api/admin/warehouse/kits              → ?type=free|conditional|service&branch_id=&active=&search=&per_page=
|                                                   GET/{id}  |  POST/PUT/DELETE — body: name, type, min_hourly_slots,
|                                                   additional_service_id, is_active, note, branch_ids[], room_ids[],
|                                                   items[{sku | warehouse_item_id, quantity}]
| GET    /api/admin/warehouse/stock-groups      → "kho" để chọn: chi nhánh dùng chung vật tư gom 1 kho
|                                                   [{key:"12,15", branch_ids:[12,15], name}]
| GET    /api/admin/warehouse/order-stocks      → ?branch_ids=12,15&need=todo|done|all&search=&per_page= — đơn cần
|                                                   kiểm phòng / thu hồi
| GET    /api/admin/warehouse/order-stocks/{order}            → chi tiết: vật tư đã cấp / đã thu / còn thu được,
|                                                                 phiếu xuất + hoàn trả, vật tư cấp thêm được
| POST   /api/admin/warehouse/order-stocks/{order}/reclaim    → { returns:[{stock_out_item_id, quantity}],
|                                                                 extras:[{warehouse_item_id, quantity}], note? }
|                                                                 + thu hồi / − cấp thêm, xong = đã xử lý
| POST   /api/admin/warehouse/order-stocks/{order}/return-all → "Đầy đủ vật tư" — hoàn lại toàn bộ
| POST   /api/admin/warehouse/order-stocks/{order}/complete   → "Không thu hồi" — đã kiểm, không thay đổi
|                                                   ({order} = id hoặc mã đơn)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/warehouse')->name('api.admin.warehouse.')->group(function () {
    Route::get('scan', [WarehouseItemController::class, 'scan'])->name('scan');

    Route::prefix('kits')->name('kits.')->group(function () {
        Route::get('/options', [WarehouseKitController::class, 'options'])->name('options');
        Route::get('/', [WarehouseKitController::class, 'index'])->name('index');
        Route::get('/{id}', [WarehouseKitController::class, 'show'])->name('show')->whereNumber('id');
        Route::post('/', [WarehouseKitController::class, 'store'])->name('store');
        Route::put('/{id}', [WarehouseKitController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [WarehouseKitController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });

    Route::get('stock-groups', [WarehouseOrderStockController::class, 'stockGroups'])->name('stock-groups');

    Route::prefix('order-stocks')->name('order-stocks.')->group(function () {
        Route::get('/', [WarehouseOrderStockController::class, 'index'])->name('index');
        Route::get('/{order}', [WarehouseOrderStockController::class, 'show'])->name('show');
        Route::post('/{order}/reclaim', [WarehouseOrderStockController::class, 'reclaim'])->name('reclaim');
        Route::post('/{order}/return-all', [WarehouseOrderStockController::class, 'returnAll'])->name('return-all');
        Route::post('/{order}/complete', [WarehouseOrderStockController::class, 'complete'])->name('complete');
    });

    Route::prefix('categories')->name('categories.')->group(function () {
        Route::get('/', [WarehouseCategoryController::class, 'index'])->name('index');
        Route::post('/', [WarehouseCategoryController::class, 'store'])->name('store');
        Route::put('/{id}', [WarehouseCategoryController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [WarehouseCategoryController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });

    Route::prefix('units')->name('units.')->group(function () {
        Route::get('/', [WarehouseUnitController::class, 'index'])->name('index');
        Route::post('/', [WarehouseUnitController::class, 'store'])->name('store');
        Route::put('/{id}', [WarehouseUnitController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [WarehouseUnitController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });

    Route::prefix('items')->name('items.')->group(function () {
        Route::get('/', [WarehouseItemController::class, 'index'])->name('index');
        Route::get('/{id}', [WarehouseItemController::class, 'show'])->name('show')->whereNumber('id');
        Route::get('/{id}/qrcode', [WarehouseItemController::class, 'qrcode'])->name('qrcode')->whereNumber('id');
        Route::get('/{id}/movements', [WarehouseItemController::class, 'movements'])->name('movements')->whereNumber('id');
        Route::post('/', [WarehouseItemController::class, 'store'])->name('store');
        Route::put('/{id}', [WarehouseItemController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [WarehouseItemController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });

    Route::prefix('stock-ins')->name('stock-ins.')->group(function () {
        Route::get('/', [WarehouseStockInController::class, 'index'])->name('index');
        Route::get('/{id}', [WarehouseStockInController::class, 'show'])->name('show')->whereNumber('id');
        Route::post('/', [WarehouseStockInController::class, 'store'])->name('store');
        Route::put('/{id}', [WarehouseStockInController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [WarehouseStockInController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });

    Route::prefix('stock-outs')->name('stock-outs.')->group(function () {
        Route::get('/', [WarehouseStockOutController::class, 'index'])->name('index');
        Route::get('/{id}', [WarehouseStockOutController::class, 'show'])->name('show')->whereNumber('id');
        Route::post('/', [WarehouseStockOutController::class, 'store'])->name('store');
        Route::put('/{id}', [WarehouseStockOutController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [WarehouseStockOutController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });

    Route::prefix('stock-returns')->name('stock-returns.')->group(function () {
        Route::get('/', [WarehouseStockReturnController::class, 'index'])->name('index');
        Route::get('/{id}', [WarehouseStockReturnController::class, 'show'])->name('show')->whereNumber('id');
        Route::post('/', [WarehouseStockReturnController::class, 'store'])->name('store');
        Route::put('/{id}', [WarehouseStockReturnController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [WarehouseStockReturnController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });

    Route::prefix('stock-checks')->name('stock-checks.')->group(function () {
        Route::get('/', [WarehouseStockCheckController::class, 'index'])->name('index');
        Route::get('/{id}', [WarehouseStockCheckController::class, 'show'])->name('show')->whereNumber('id');
        Route::post('/', [WarehouseStockCheckController::class, 'store'])->name('store');
        Route::put('/{id}', [WarehouseStockCheckController::class, 'update'])->name('update')->whereNumber('id');
        Route::delete('/{id}', [WarehouseStockCheckController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });
});

/*
|--------------------------------------------------------------------------
| Camera — Xem camera trực tiếp cho app riêng (App\Models\Camera, cùng dữ liệu với menu "Camera" và
| trang "Xem camera" trên CMS — App\Filament\Pages\CameraMonitor). Camera là danh mục THAM CHIẾU tới
| nguồn có sẵn trong Frigate (server NVR riêng, ngoài dự án này) qua "stream_key" — xem docblock
| App\Models\Camera và App\Http\Controllers\Api\Admin\CameraController.
|
| Cách hoạt động: server 365home-cms tự đăng nhập Frigate bằng tài khoản cấu hình sẵn (Cấu hình web
| > Camera trên CMS, App\Models\CameraSetting — RIÊNG TỪNG ĐỐI TÁC — + App\Services\
| FrigateSessionClient) — app/KHÔNG
| BAO GIỜ cần biết tài khoản Frigate. Mỗi camera trả về sẵn 1 "ws_url" — 1 địa chỉ WebSocket đã ký
| token (App\Support\CameraWsToken, hạn dùng 12 tiếng), app chỉ cần mở kết nối WebSocket tới đúng
| địa chỉ đó là nhận được luồng video, không cần gọi thêm API nào khác để "đăng nhập" camera.
|
| GET /api/admin/cameras          → Toàn bộ camera trong phạm vi tài khoản (super_admin: tất cả;
|                                    tài khoản thường: đúng đối tác + chi nhánh được phép xem — cùng
|                                    phạm vi App\Models\User::effectiveBranchIds()).
|                                    ?status=1 (mặc định) chỉ lấy camera đang bật, ?status=all lấy cả
|                                    camera đang tắt, ?status=0 chỉ lấy camera đang tắt.
|                                    ?branch_id= lọc thêm đúng 1 chi nhánh cụ thể.
|                                    Response:
|                                    {
|                                      "go2rtc_configured": true,   // false = CMS chưa cấu hình
|                                                                   // server Frigate, "data" sẽ có
|                                                                   // ws_url = null cho mọi camera
|                                      "data": [
|                                        {
|                                          "id": 14,
|                                          "name": "Lầu 1 (254)",
|                                          "branch": { "id": 167, "name": "254 Xuân Thủy, An Bình, Cần Thơ" },
|                                          "status": true,
|                                          "ws_url": "wss://<domain>/ws/camera-proxy?token=<đã ký, hạn 12h>",
|                                          "note": null
|                                        },
|                                        ...
|                                      ]
|                                    }
| GET /api/admin/cameras/{id}     → 1 camera, kèm ws_url MỚI (dùng để làm mới token khi token cũ đã
|                                    hết hạn sau 12 tiếng, không cần gọi lại toàn bộ danh sách).
|
| Phát video từ "ws_url": đây là giao thức riêng của go2rtc (MSE-qua-WebSocket), KHÔNG PHẢI file
| video phát trực tiếp qua <video src=...> hay HLS thông thường — client phải:
|   1. Mở kết nối WebSocket tới "ws_url".
|   2. Gửi lên 1 tin nhắn JSON dạng văn bản: {"type":"mse","value":"<danh sách codec, phân cách bởi
|      dấu phẩy, KHÔNG có mime prefix>"} — ví dụ value:
|      "avc1.640029,avc1.64002A,avc1.640033,hvc1.1.6.L153.B0,mp4a.40.2,mp4a.40.5,flac,opus"
|      (danh sách đầy đủ mọi codec go2rtc có thể trả, gửi hết 1 lần, server tự chọn đúng codec camera
|      đang có sẵn — không cần app tự dò codec).
|   3. Server trả về 1 tin JSON xác nhận {"type":"mse","value":"video/mp4; codecs=\"...\""} rồi bắt
|      đầu gửi liên tục các khung NHỊ PHÂN (dữ liệu video fragment MP4) — nối các khung này vào
|      MediaSource/SourceBuffer (Web) hoặc thư viện tương đương hỗ trợ "fragmented MP4 qua WebSocket"
|      phía app (Android/iOS/React Native/Flutter — KHÔNG có sẵn <video-rtc> như bản web, cần tìm/
|      viết client tương thích giao thức này riêng cho app, xem public/vendor/go2rtc/video-rtc.js để
|      đối chiếu THAM KHẢO cách web đang làm nếu cần viết lại bằng ngôn ngữ khác).
| Không tự đoán/viết lại giao thức này khác đi — sai lệch dù nhỏ (thứ tự bước, định dạng chuỗi
| "value") khiến go2rtc không phản hồi gì mà không báo lỗi rõ ràng, đã tự xác nhận qua thực tế khi
| làm trang web.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/cameras')->name('api.admin.cameras.')->group(function () {
    Route::get('/', [AdminCameraController::class, 'index'])->name('index');
    Route::get('/{id}', [AdminCameraController::class, 'show'])->name('show')->whereNumber('id');
    Route::post('/{id}/health-check', [AdminCameraController::class, 'health'])->name('health')->whereNumber('id');
    Route::post('/{id}/sync-source', [AdminCameraController::class, 'syncSource'])->name('sync-source')->whereNumber('id');
    Route::post('/', [AdminCameraController::class, 'store'])->name('store');
    Route::match(['put', 'patch'], '/{id}', [AdminCameraController::class, 'update'])->name('update')->whereNumber('id');
    Route::delete('/{id}', [AdminCameraController::class, 'destroy'])->name('destroy')->whereNumber('id');

    // Xem lại lịch sử ghi hình + ghi hình thủ công — xem App\Services\FrigateApiClient để biết
    // đúng endpoint Frigate thật đứng sau các route này.
    Route::get('/{id}/recordings/summary', [CameraRecordingController::class, 'summary'])->name('recordings.summary')->whereNumber('id');
    Route::get('/{id}/recordings', [CameraRecordingController::class, 'index'])->name('recordings.index')->whereNumber('id');
    Route::get('/{id}/events', [CameraRecordingController::class, 'events'])->name('events.index')->whereNumber('id');
    Route::get('/{id}/latest-image-url', [CameraRecordingController::class, 'latestImageUrl'])->name('latest-image-url')->whereNumber('id');
    Route::get('/{id}/live-options', [CameraRecordingController::class, 'liveOptions'])->name('live-options')->whereNumber('id');
    Route::get('/{id}/events/{eventId}/media-url', [CameraRecordingController::class, 'eventMediaUrl'])->name('events.media-url')->whereNumber('id');
    Route::get('/{id}/playback-url', [CameraRecordingController::class, 'playbackUrl'])->name('playback-url')->whereNumber('id');
    Route::post('/{id}/recording/start', [CameraRecordingController::class, 'start'])->name('recording.start')->whereNumber('id');
    Route::post('/{id}/recording/{eventId}/stop', [CameraRecordingController::class, 'stop'])->name('recording.stop')->whereNumber('id');
});

// Proxy phát lại lịch sử ghi hình (HLS) — CÔNG KHAI (không qua auth:sanctum, xem lý do ở
// App\Http\Controllers\Api\CameraMediaProxyController), tự bảo vệ bằng CameraMediaToken ký hạn ngắn.
Route::get('camera-media/{token}/{filename}', [CameraMediaProxyController::class, 'stream'])
    ->where('filename', '.*')
    ->name('api.camera-media.stream');

// Cấu hình server go2rtc/Frigate RIÊNG TỪNG ĐỐI TÁC — xem giải thích quyền hạn ở
// App\Http\Controllers\Api\Admin\CameraSettingsController (chỉ super_admin/page_ManageCamera).
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/camera-settings')->name('api.admin.camera-settings.')->group(function () {
    Route::get('partners', [CameraSettingsController::class, 'partners'])->name('partners');
    Route::get('/', [CameraSettingsController::class, 'show'])->name('show');
    Route::match(['put', 'patch'], '/', [CameraSettingsController::class, 'update'])->name('update');
    Route::post('test', [CameraSettingsController::class, 'test'])->name('test');
});

// Danh mục lựa chọn camera (gateway, loại kết nối, hãng, tính năng) để FE dựng form động.
Route::middleware(['auth:sanctum', 'admin.api'])->get('admin/camera-options', CameraOptionsController::class)->name('api.admin.camera-options');

/*
|--------------------------------------------------------------------------
| Thuê xe — quản trị (chỉ Super Admin), bản REST của màn CMS "Thuê xe". Docblock: Modules\VehicleRental\App\Http\Controllers\VehicleRentalAdminController.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/vehicle-rental')->name('api.admin.vehicle-rental.')
    ->controller(\Modules\VehicleRental\App\Http\Controllers\VehicleRentalAdminController::class)->group(function () {
        Route::get('vehicles', 'index')->name('vehicles.index');
        Route::post('vehicles', 'store')->name('vehicles.store');
        Route::get('vehicles/{id}', 'show')->whereNumber('id')->name('vehicles.show');
        Route::match(['put', 'patch'], 'vehicles/{id}', 'update')->whereNumber('id')->name('vehicles.update');
        Route::delete('vehicles/{id}', 'destroy')->whereNumber('id')->name('vehicles.destroy');
        Route::put('vehicles/{id}/rate-plans', 'syncRatePlans')->whereNumber('id')->name('vehicles.rate-plans');
        Route::post('vehicles/{id}/rentable', 'rentable')->whereNumber('id')->name('vehicles.rentable');
        Route::get('vehicles/{id}/blocks', 'blocks')->whereNumber('id')->name('vehicles.blocks.index');
        Route::post('vehicles/{id}/blocks', 'storeBlock')->whereNumber('id')->name('vehicles.blocks.store');
        Route::delete('vehicles/{id}/blocks/{blockId}', 'destroyBlock')->whereNumber(['id', 'blockId'])->name('vehicles.blocks.destroy');
        Route::get('bookings', 'bookingsIndex')->name('bookings.index');
        Route::get('bookings/{code}', 'bookingShow')->name('bookings.show');
        Route::post('bookings/{code}/cancel', 'bookingCancel')->name('bookings.cancel');
        Route::post('bookings/{code}/refunded', 'bookingRefunded')->name('bookings.refunded');
    });

// Thuê xe — vận hành quầy: giấy tờ khách, giao xe, nhận xe, phụ phí, tất toán (Super Admin hoặc vai trò "Nhân viên thuê xe").
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/vehicle-rental')->name('api.admin.vehicle-rental.')
    ->controller(\Modules\VehicleRental\App\Http\Controllers\VehicleRentalAdminController::class)->group(function () {
        Route::get('documents', 'documentsIndex')->name('documents.index');
        Route::get('documents/{customerId}', 'documentShow')->name('documents.show');
        Route::post('documents/{customerId}/approve', 'documentApprove')->name('documents.approve');
        Route::post('documents/{customerId}/reject', 'documentReject')->name('documents.reject');
        Route::post('bookings/{code}/confirm-payment', 'bookingConfirmPayment')->middleware('throttle:30,1')->name('bookings.confirm-payment');
        Route::post('bookings/{code}/pickup', 'pickup')->middleware('throttle:30,1')->name('bookings.pickup');
        Route::post('bookings/{code}/return', 'returnVehicle')->middleware('throttle:30,1')->name('bookings.return');
        Route::post('bookings/{code}/charges', 'chargeStore')->name('bookings.charges.store');
        Route::delete('bookings/{code}/charges/{chargeId}', 'chargeDestroy')->whereNumber('chargeId')->name('bookings.charges.destroy');
        Route::post('bookings/{code}/settle', 'settle')->name('bookings.settle');
        Route::post('bookings/{code}/no-show', 'noShow')->name('bookings.no-show');
    });

// Thuê xe — lịch xe dạng Gantt (Super Admin hoặc vai trò "Nhân viên thuê xe").
Route::middleware(['auth:sanctum', 'admin.api'])->get('admin/vehicle-rental/schedule', [\Modules\VehicleRental\App\Http\Controllers\VehicleRentalAdminController::class, 'schedule'])
    ->name('api.admin.vehicle-rental.schedule');

/*
|--------------------------------------------------------------------------
| GPS Motrak (Modules/Motrak) — API nội bộ, CHỈ đọc dữ liệu đã lưu ở DB 365home (không gọi Motrak khi truy cập).
| Xem: Super Admin hoặc vai trò "Quản lý GPS". Cấu hình / đồng bộ / ánh xạ: chỉ Super Admin. Không bao giờ trả Token.
| Docblock: Modules\Motrak\App\Http\Controllers\MotrakApiController.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/gps')->name('api.admin.gps.')
    ->controller(\Modules\Motrak\App\Http\Controllers\MotrakApiController::class)->group(function () {
        Route::get('status', 'overview')->name('status');
        Route::get('vehicles', 'vehicles')->name('vehicles.index');
        Route::get('vehicles/{vehicleId}', 'show')->name('vehicles.show');
        Route::get('vehicles/{vehicleId}/location', 'location')->name('vehicles.location');
        Route::get('vehicles/{vehicleId}/history', 'history')->name('vehicles.history');
        Route::put('vehicles/{vehicleId}/mapping', 'mappingUpdate')->name('vehicles.mapping');
        Route::get('rental-suggestions', 'suggestions')->name('rental-suggestions');
        Route::post('rental-suggestions/apply', 'suggestionsApply')->name('rental-suggestions.apply');
        Route::get('settings', 'settingsShow')->name('settings.show');
        Route::put('settings', 'settingsUpdate')->name('settings.update');
        Route::put('settings/token', 'tokenSave')->middleware('throttle:10,1')->name('settings.token.save');
        Route::delete('settings/token', 'tokenDelete')->name('settings.token.delete');
        Route::put('settings/credentials', 'credentialsSave')->middleware('throttle:10,1')->name('settings.credentials.save');
        Route::delete('settings/credentials', 'credentialsDelete')->name('settings.credentials.delete');
        Route::post('test-connection', 'testConnection')->middleware('throttle:10,1')->name('test-connection');
        Route::post('sync', 'syncNow')->middleware('throttle:10,1')->name('sync');
        Route::get('sync-logs', 'syncLogs')->name('sync-logs');
    });

// Thuê xe + GPS Motrak: vị trí xe, hành trình theo đơn, cảnh báo GPS (Super Admin hoặc vai trò "Nhân viên thuê xe"; chỉ đọc dữ liệu đã đồng bộ).
Route::middleware(['auth:sanctum', 'admin.api'])->prefix('admin/vehicle-rental')->name('api.admin.vehicle-rental.')
    ->controller(\Modules\VehicleRental\App\Http\Controllers\VehicleRentalAdminController::class)->group(function () {
        Route::get('vehicles/{id}/gps', 'vehicleGps')->whereNumber('id')->name('vehicles.gps');
        Route::get('bookings/{code}/track', 'bookingTrack')->name('bookings.track');
        Route::get('gps-alerts', 'gpsAlerts')->name('gps-alerts.index');
        Route::post('gps-alerts/{id}/ack', 'gpsAlertAck')->whereNumber('id')->name('gps-alerts.ack');
    });
