<?php

use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\KosDashboardController;
use App\Http\Controllers\KosManagementController;
use App\Http\Controllers\KosPhotoController;
use App\Http\Controllers\KosRegistrationController;
use App\Http\Controllers\LegacyPublicApiController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\PublicKosController;
use App\Http\Controllers\ResidentInviteController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RoomManagementController;
use App\Http\Controllers\TenancyController;
use App\Http\Controllers\TenancyRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/public')->group(function () {
    Route::get('campuses', [PublicKosController::class, 'campuses'])->middleware('throttle:60,1');
    Route::get('kos', [PublicKosController::class, 'index'])->middleware('throttle:60,1');
    Route::get('kos/featured', [PublicKosController::class, 'featured'])->middleware('throttle:60,1');
    Route::get('kos/{slug}', [PublicKosController::class, 'show'])
        ->where('slug', '[a-z0-9-]{1,160}')
        ->middleware('throttle:60,1');
    Route::post('kos/{slug}/promotion/{event}', [PublicKosController::class, 'recordPromotionEvent'])
        ->where('slug', '[a-z0-9-]{1,160}')
        ->whereIn('event', ['view', 'click'])
        ->middleware('throttle:60,1');
    Route::get('kos-photos/{file}', [LegacyPublicApiController::class, 'photo'])
        ->where('file', '[a-f0-9]{32}\.(jpg|png|webp)')
        ->middleware('throttle:600,1');
    Route::get('avatars/{file}', [LegacyPublicApiController::class, 'avatar'])
        ->where('file', '[a-f0-9]{32}\.(jpg|png|webp)')
        ->middleware('throttle:600,1');
    Route::get('kos/{slug}/reviews', [ReviewController::class, 'index'])
        ->where('slug', '[a-z0-9-]{1,160}')
        ->middleware('throttle:60,1');
});

Route::middleware(['auth', 'throttle:30,1'])->prefix('api/kos/{kosId}')->group(function () {
    Route::get('', [KosManagementController::class, 'get'])->whereNumber('kosId');
    Route::put('', [KosManagementController::class, 'update'])->whereNumber('kosId');
    Route::get('summary', [KosManagementController::class, 'summary'])->whereNumber('kosId');
    Route::post('deactivation', [KosRegistrationController::class, 'requestDeactivation'])->whereNumber('kosId');
    Route::delete('deactivation', [KosRegistrationController::class, 'cancelDeactivation'])->whereNumber('kosId');
    Route::get('members', [KosManagementController::class, 'members'])->whereNumber('kosId');
    Route::delete('members/{userId}', [KosManagementController::class, 'removeManager'])
        ->whereNumber('kosId')
        ->whereNumber('userId');
    Route::get('chat', [ChatController::class, 'index'])->whereNumber('kosId');
    Route::post('chat', [ChatController::class, 'post'])->whereNumber('kosId');
    Route::post('chat/read', [ChatController::class, 'markRead'])->whereNumber('kosId');
    Route::post('reviews', [ReviewController::class, 'create'])->whereNumber('kosId');
    Route::patch('reviews/{reviewId}/name', [ReviewController::class, 'setNameVisibility'])
        ->whereNumber('kosId')
        ->whereNumber('reviewId');
    Route::patch('reviews/{reviewId}/avatar', [ReviewController::class, 'setAvatarVisibility'])
        ->whereNumber('kosId')
        ->whereNumber('reviewId');
    Route::delete('reviews/{reviewId}', [ReviewController::class, 'delete'])
        ->whereNumber('kosId')
        ->whereNumber('reviewId');
    Route::post('reviews/{reviewId}/like', [ReviewController::class, 'like'])
        ->whereNumber('kosId')
        ->whereNumber('reviewId');
    Route::delete('reviews/{reviewId}/like', [ReviewController::class, 'unlike'])
        ->whereNumber('kosId')
        ->whereNumber('reviewId');
    Route::post('reviews/{reviewId}/reply', [ReviewController::class, 'reply'])
        ->whereNumber('kosId')
        ->whereNumber('reviewId');
    Route::delete('reviews/{reviewId}/reply', [ReviewController::class, 'deleteReply'])
        ->whereNumber('kosId')
        ->whereNumber('reviewId');
});

Route::middleware(['auth', 'throttle:30,1'])->prefix('api')->group(function () {
    Route::get('me/notifications', [NotificationController::class, 'index']);
    Route::get('me/notifications/unread', [NotificationController::class, 'unread']);
    Route::post('me/notifications-read-all', [NotificationController::class, 'readAll']);
    Route::post('me/notifications/{notificationId}/read', [NotificationController::class, 'read'])
        ->whereNumber('notificationId');
    Route::post('kos/{kosId}/notifications/read', [NotificationController::class, 'readKos'])
        ->whereNumber('kosId');
});

Route::middleware(['auth', 'verified', 'admin.two-factor', 'throttle:30,1'])->prefix('api')->group(function () {
    Route::get('kos/{kosId}/promotion', [PromotionController::class, 'ownerOverview'])->whereNumber('kosId');
    Route::get('admin/promotions', [PromotionController::class, 'adminList']);
    Route::get('admin/promotion-metrics', [PromotionController::class, 'adminMetrics']);
    Route::get('admin/promotion-settings', [PromotionController::class, 'adminSettings']);
    Route::put('admin/payment-methods/{code}', [PromotionController::class, 'updateMethod'])->whereAlpha('code');
    Route::post('admin/payment-methods/{code}/logo', [PromotionController::class, 'updateLogo'])->whereAlpha('code');
    Route::get('admin/promotions/{promotionId}/proof', [PromotionController::class, 'proof'])
        ->whereNumber('promotionId');
    Route::post('admin/promotions/{promotionId}/decide', [PromotionController::class, 'decide'])
        ->whereNumber('promotionId');
    Route::post('admin/promotions/{promotionId}/pause', [PromotionController::class, 'pause'])
        ->whereNumber('promotionId');
    Route::post('admin/promo-packages', [\App\Http\Controllers\PromotionPackageController::class, 'save']);
    Route::post('admin/promo-packages/{packageId}', [\App\Http\Controllers\PromotionPackageController::class, 'save'])->whereNumber('packageId');
    Route::post('admin/promo-packages/{packageId}/toggle', [\App\Http\Controllers\PromotionPackageController::class, 'toggle'])->whereNumber('packageId');
    Route::delete('admin/promo-packages/{packageId}', [\App\Http\Controllers\PromotionPackageController::class, 'destroy'])->whereNumber('packageId');
});

Route::middleware(['auth', 'verified', 'throttle:10,1'])->group(function () {
    Route::post('api/kos/{kosId}/promotion', [PromotionController::class, 'submit'])
        ->whereNumber('kosId');
});

Route::middleware(['auth', 'throttle:60,1'])->prefix('api')->group(function () {
    Route::get('dashboard', \App\Http\Controllers\DashboardController::class);
    Route::get('admin/appeals', [\App\Http\Controllers\AppealController::class, 'index']);
    Route::get('appeals/{requestId}', [\App\Http\Controllers\AppealController::class, 'show'])->whereNumber('requestId');
    Route::post('appeals/{requestId}', [\App\Http\Controllers\AppealController::class, 'store'])->whereNumber('requestId');
    Route::post('appeals/{requestId}/remind', [\App\Http\Controllers\AppealController::class, 'remind'])->whereNumber('requestId');
    Route::post('appeals/{requestId}/reject', [\App\Http\Controllers\AppealController::class, 'reject'])->whereNumber('requestId');
    Route::post('appeals/{requestId}/approve', [\App\Http\Controllers\AppealController::class, 'approve'])->whereNumber('requestId');
});

Route::post('api/me/avatar', [AvatarController::class, 'upload'])
    ->middleware(['auth', 'throttle:6,1']);

Route::post('api/me/cover', [AvatarController::class, 'cover'])
    ->middleware(['auth', 'throttle:6,1']);

Route::middleware(['auth', 'throttle:60,1'])->prefix('api/kos/{kosId}')->group(function () {
    Route::get('announcements', [AnnouncementController::class, 'index'])->whereNumber('kosId');
    Route::post('announcements', [AnnouncementController::class, 'create'])->whereNumber('kosId');
    Route::put('announcements/{announcementId}', [AnnouncementController::class, 'update'])
        ->whereNumber('kosId')
        ->whereNumber('announcementId');
    Route::delete('announcements/{announcementId}', [AnnouncementController::class, 'delete'])
        ->whereNumber('kosId')
        ->whereNumber('announcementId');
    Route::get('room-types', [RoomManagementController::class, 'roomTypes'])->whereNumber('kosId');
    Route::post('room-types', [RoomManagementController::class, 'createRoomType'])->whereNumber('kosId');
    Route::put('room-types/{typeId}', [RoomManagementController::class, 'updateRoomType'])
        ->whereNumber('kosId')
        ->whereNumber('typeId');
    Route::delete('room-types/{typeId}', [RoomManagementController::class, 'deleteRoomType'])
        ->whereNumber('kosId')
        ->whereNumber('typeId');
    Route::get('rooms', [RoomManagementController::class, 'rooms'])->whereNumber('kosId');
    Route::post('rooms', [RoomManagementController::class, 'createRoom'])->whereNumber('kosId');
    Route::patch('rooms/{roomId}', [RoomManagementController::class, 'setRoomStatus'])
        ->whereNumber('kosId')
        ->whereNumber('roomId');
});

Route::middleware(['auth', 'throttle:30,1'])->prefix('api/kos/{kosId}')->group(function () {
    Route::get('tenancies', [TenancyController::class, 'index'])->whereNumber('kosId');
    Route::post('tenancies', [TenancyController::class, 'create'])->whereNumber('kosId');
    Route::post('tenancies/{tenancyId}/end', [TenancyController::class, 'end'])
        ->whereNumber('kosId')
        ->whereNumber('tenancyId');
    Route::get('requests', [TenancyRequestController::class, 'index'])->whereNumber('kosId');
    Route::post('requests/{requestId}/decide', [TenancyRequestController::class, 'decide'])
        ->whereNumber('kosId')
        ->whereNumber('requestId');
    Route::delete('tenancies/{tenancyId}/access', [TenancyController::class, 'revokeAccess'])
        ->whereNumber('kosId')
        ->whereNumber('tenancyId');
    Route::get('my/tenancy', [TenancyController::class, 'myTenancy'])->whereNumber('kosId');
    Route::get('my/requests', [TenancyRequestController::class, 'myRequests'])->whereNumber('kosId');
    Route::get('my/room-options', [TenancyRequestController::class, 'roomOptions'])->whereNumber('kosId');
    Route::get('my/adjustments', [\App\Http\Controllers\BillingController::class, 'myAdjustments'])->whereNumber('kosId');
    Route::post('my/invoices/{invoiceId}/adjust', [\App\Http\Controllers\BillingController::class, 'requestAdjustment'])->whereNumber('kosId')->whereNumber('invoiceId');
    Route::post('my/requests', [TenancyRequestController::class, 'create'])->whereNumber('kosId');
    Route::patch('my/directory-visibility', [TenancyController::class, 'setDirectoryVisibility'])
        ->whereNumber('kosId');
    Route::get('residents', [TenancyController::class, 'residents'])->whereNumber('kosId');
    Route::get('invoices', [BillingController::class, 'invoices'])->whereNumber('kosId');
    Route::post('invoices/generate', [BillingController::class, 'generate'])->whereNumber('kosId');
    Route::post('invoices/{invoiceId}/adjust', [BillingController::class, 'adjustInvoice'])
        ->whereNumber('kosId')
        ->whereNumber('invoiceId');
    Route::post('invoices/{invoiceId}/cash', [BillingController::class, 'recordCash'])
        ->whereNumber('kosId')
        ->whereNumber('invoiceId');
    Route::get('adjustments', [BillingController::class, 'adjustments'])->whereNumber('kosId');
    Route::post('adjustments/{adjustmentId}/decide', [BillingController::class, 'decideAdjustment'])
        ->whereNumber('kosId')
        ->whereNumber('adjustmentId');
    Route::get('my/invoices', [BillingController::class, 'myInvoices'])->whereNumber('kosId');
    Route::post('my/invoices/{invoiceId}/pay', [BillingController::class, 'submitTransfer'])
        ->whereNumber('kosId')
        ->whereNumber('invoiceId');
    Route::get('my/payments', [BillingController::class, 'myPayments'])->whereNumber('kosId');
    Route::get('payments', [BillingController::class, 'payments'])->whereNumber('kosId');
    Route::post('payments/{paymentId}/confirm', [BillingController::class, 'confirmPayment'])
        ->whereNumber('kosId')
        ->whereNumber('paymentId');
    Route::post('payments/{paymentId}/reject', [BillingController::class, 'rejectPayment'])
        ->whereNumber('kosId')
        ->whereNumber('paymentId');
    Route::get('payments/{paymentId}/proof', [BillingController::class, 'proof'])
        ->whereNumber('kosId')
        ->whereNumber('paymentId');
});

Route::middleware(['auth', 'throttle:10,1'])->group(function () {
    Route::post('api/kos', [KosRegistrationController::class, 'create']);
    Route::post('api/invites/accept', [KosRegistrationController::class, 'acceptInvite']);
    Route::post('api/kos/{kosId}/invites', [KosRegistrationController::class, 'createInvite'])
        ->whereNumber('kosId');
});

Route::middleware(['auth', 'verified', 'admin.two-factor', 'throttle:30,1'])->group(function () {
    Route::get('/admin/property-applications', [KosRegistrationController::class, 'adminPage']);
    Route::get('/admin/properties', [KosRegistrationController::class, 'adminKosPage']);
    Route::get('/admin/properties/history', [KosRegistrationController::class, 'adminKosPage']);
    Route::get('/admin/dashboard', [KosRegistrationController::class, 'adminDashboard']);
    Route::get('/admin/properties/{kosId}', [KosRegistrationController::class, 'adminKosDetail'])->whereNumber('kosId');
    Route::post('api/admin/kos/{kosId}/deactivation', [KosRegistrationController::class, 'decideDeactivation'])->whereNumber('kosId');
    Route::post('api/admin/kos/{kosId}/status', [KosRegistrationController::class, 'setKosStatus'])->whereNumber('kosId');
    Route::get('api/admin/kos-requests', [KosRegistrationController::class, 'adminRequests']);
    Route::get('api/admin/kos', [KosRegistrationController::class, 'adminKosList']);
    Route::get('api/admin/kos-requests/count', [KosRegistrationController::class, 'adminPendingCount']);
    Route::post('api/admin/kos-requests/{requestId}/decide', [KosRegistrationController::class, 'decideKosRegistration'])
        ->whereNumber('requestId');
});

Route::middleware(['auth', 'throttle:30,1'])->group(function () {
    Route::get('api/kos/{kosId}/photos', [KosPhotoController::class, 'index'])
        ->whereNumber('kosId');
    Route::post('api/kos/{kosId}/photos', [KosPhotoController::class, 'upload'])
        ->whereNumber('kosId');
    Route::delete('api/kos/{kosId}/photos/{photoId}', [KosPhotoController::class, 'delete'])
        ->whereNumber('kosId')
        ->whereNumber('photoId');
    Route::post('api/me/kos/{kosId}/photos', [KosPhotoController::class, 'uploadForApplicant'])
        ->whereNumber('kosId');
});

Route::get('/properties/{kosId}/rooms', [RoomManagementController::class, 'page'])
    ->middleware(['auth', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/rooms/create', [RoomManagementController::class, 'page'])
    ->middleware(['auth', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/rooms/types/create', [RoomManagementController::class, 'page'])
    ->middleware(['auth', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/rooms/types/{typeId}/edit', [RoomManagementController::class, 'page'])
    ->middleware(['auth', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}')
    ->whereNumber('typeId');
Route::get('/properties/{kosId}/rooms/types', [RoomManagementController::class, 'page'])
    ->middleware(['auth', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/billing/adjustment', fn (string $kosId) => redirect("/kos/{$kosId}/approvals"))
    ->middleware(['auth', 'verified'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/billing/{tab}', [BillingController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}')
    ->whereIn('tab', ['adjustment', 'payments']);
Route::get('/properties/{kosId}/promotion/history', [PromotionController::class, 'ownerPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/my-tenancy/{tab}', [TenancyController::class, 'myTenancyPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}')
    ->whereIn('tab', ['bills', 'payments', 'requests', 'privacy']);
Route::redirect('/admin/property-applications/appeals', '/admin/appeals');
Route::get('/admin/appeals', [\App\Http\Controllers\AppealController::class, 'adminList'])
    ->middleware(['auth', 'verified', 'admin.two-factor', 'throttle:60,1']);
Route::get('/properties/{kosId}/appeal', [\App\Http\Controllers\AppealController::class, 'suspension'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/admin/promotions/{tab}', [PromotionController::class, 'adminPage'])
    ->middleware(['auth', 'verified', 'admin.two-factor', 'throttle:60,1'])
    ->whereIn('tab', ['packages', 'history', 'analytics', 'payment-methods']);
Route::get('/properties/{kosId}/dashboard', [KosManagementController::class, 'dashboardPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/promotion', [PromotionController::class, 'ownerPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/admin/promotions', [PromotionController::class, 'adminPage'])
    ->middleware(['auth', 'verified', 'admin.two-factor', 'throttle:60,1']);
Route::get('/properties/{kosId}/settings', [KosManagementController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/members', [KosManagementController::class, 'membersPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');

Route::get('/properties/{kosId}/tenancies', [TenancyController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/tenancies/create', [TenancyController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/residents', [TenancyController::class, 'residentsPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/my-tenancy', [TenancyController::class, 'myTenancyPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/approvals/{sumber}/{id}', [TenancyRequestController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}')
    ->whereIn('sumber', ['request', 'adjustment', 'invite'])
    ->whereNumber('id');
Route::get('/properties/{kosId}/tenancies/{id}/{aksi}', [TenancyController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}')
    ->whereNumber('id')
    ->whereIn('aksi', ['detail', 'end']);
Route::get('/properties/{kosId}/billing/{invoiceId}/{aksi}', [BillingController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}')
    ->whereNumber('invoiceId')
    ->whereIn('aksi', ['cash', 'adjustment', 'payments']);
Route::get('/properties/{kosId}/approvals', [TenancyRequestController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/announcements', [AnnouncementController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/announcements/create', [AnnouncementController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/announcements/{announcementId}/edit', [AnnouncementController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}')
    ->whereNumber('announcementId');
Route::get('/properties/{kosId}/billing', [BillingController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/chat', [ChatController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/properties/{kosId}/reviews', [ReviewController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');
Route::get('/notifications', [NotificationController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1']);

Route::get('/k/{slug}', [PublicKosController::class, 'page'])
    ->where('slug', '[a-z0-9-]{1,160}');

Route::inertia('/', 'Welcome')->name('home');
Route::inertia('search', 'Welcome');

foreach (['about', 'recommendations', 'how-it-works', 'find', 'popular'] as $section) {
    Route::inertia($section, 'Welcome');
}

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', KosDashboardController::class)->name('dashboard');
    Route::inertia('register-property', 'DaftarKos');
});

Route::middleware(['auth'])->group(function () {
    Route::redirect('/app', '/dashboard')->name('legacy.app');
    Route::redirect('/profile', '/settings/profile')->name('legacy.profile');
    Route::redirect('/admin', '/admin/dashboard')->name('legacy.admin');

    Route::get('/properties/{kosId}/tenants', fn (int $kosId) => redirect("/kos/{$kosId}/tenancies"))
        ->where('kosId', '[a-z0-9-]{1,160}');
    Route::get('/properties/{kosId}/invoices', fn (int $kosId) => redirect("/kos/{$kosId}/billing"))
        ->where('kosId', '[a-z0-9-]{1,160}');
    Route::get('/properties/{kosId}/me', fn (int $kosId) => redirect("/kos/{$kosId}/my-tenancy"))
        ->where('kosId', '[a-z0-9-]{1,160}');
});

Route::get('/appeals/{requestId}', [\App\Http\Controllers\AppealController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->whereNumber('requestId');
Route::get('/admin/appeals/{requestId}', [\App\Http\Controllers\AppealController::class, 'page'])
    ->middleware(['auth', 'verified', 'admin.two-factor', 'throttle:60,1'])
    ->whereNumber('requestId');

Route::get('/approval-history', [\App\Http\Controllers\AppealController::class, 'history'])
    ->middleware(['auth', 'verified', 'throttle:60,1']);

Route::middleware(['auth', 'throttle:30,1'])->prefix('api/kos/{kosId}/resident-invites')->group(function () {
    Route::get('', [ResidentInviteController::class, 'index'])->whereNumber('kosId');
    Route::post('', [ResidentInviteController::class, 'create'])->whereNumber('kosId');
    Route::post('{inviteId}/decide', [ResidentInviteController::class, 'decide'])->whereNumber('kosId')->whereNumber('inviteId');
    Route::delete('{inviteId}', [ResidentInviteController::class, 'cancel'])->whereNumber('kosId')->whereNumber('inviteId');
});

Route::middleware(['auth', 'verified', 'throttle:20,1'])->group(function () {
    Route::get('invite/{token}', [ResidentInviteController::class, 'show'])->where('token', '[A-Za-z0-9]{48}');
    Route::post('api/invitations/{token}', [ResidentInviteController::class, 'submit'])->where('token', '[A-Za-z0-9]{48}');
});

require __DIR__.'/settings.php';

Route::get('/detail', fn () => \Inertia\Inertia::render('DetailData'))->middleware(['auth', 'verified']);

Route::get('/properties/{kosId}/promotion/detail/{promotionId}', [\App\Http\Controllers\PromotionController::class, 'ownerDetail'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}')
    ->whereNumber('promotionId');

Route::inertia('terms', 'Legal', ['halaman' => 'syarat']);
Route::inertia('privacy', 'Legal', ['halaman' => 'privasi']);
Route::inertia('cookies', 'Legal', ['halaman' => 'cookie']);
Route::get('faq', fn () => auth()->check() ? redirect('/help') : \Inertia\Inertia::render('Faq'));
Route::inertia('help', 'Bantuan')->middleware('auth');

Route::get('/admin/promotions/detail/{promotionId}', [\App\Http\Controllers\PromotionController::class, 'adminDetail'])
    ->middleware(['auth', 'verified', 'admin.two-factor', 'throttle:60,1'])
    ->whereNumber('promotionId');

Route::middleware(['auth', 'verified', 'admin.two-factor', 'throttle:60,1'])->group(function () {
    Route::get('/admin/promo-packages/create', [\App\Http\Controllers\PromotionPackageController::class, 'form']);
    Route::get('/admin/promo-packages/{packageId}/edit', [\App\Http\Controllers\PromotionPackageController::class, 'form'])->whereNumber('packageId');
});


Route::redirect('/tentang', '/about');
Route::redirect('/rekomendasi', '/recommendations');
Route::redirect('/langkah', '/how-it-works');
Route::redirect('/pencarian', '/find');
Route::redirect('/populer', '/popular');
Route::redirect('/undangan/{token}', '/invite/{token}');
Route::redirect('/admin/promotions/paket', '/admin/promotions/packages');
Route::redirect('/admin/promotions/riwayat', '/admin/promotions/history');
Route::redirect('/admin/promotions/analitik', '/admin/promotions/analytics');
Route::redirect('/admin/promotions/instruksi', '/admin/promotions/payment-methods');
Route::permanentRedirect('/riwayat-persetujuan', '/approval-history');
Route::permanentRedirect('/daftar-kos', '/register-property');
Route::permanentRedirect('/syarat-ketentuan', '/terms');
Route::permanentRedirect('/kebijakan-privasi', '/privacy');
Route::permanentRedirect('/kebijakan-cookie', '/cookies');
Route::permanentRedirect('/bantuan', '/help');
Route::permanentRedirect('/banding/{id}', '/appeals/{id}');
Route::permanentRedirect('/admin/banding/{id}', '/admin/appeals/{id}');
Route::permanentRedirect('/admin/kos-requests/banding', '/admin/kos-requests/appeals');
Route::permanentRedirect('/kos/{kosId}/rooms/tipe', '/kos/{kosId}/rooms/types');
Route::permanentRedirect('/kos/{kosId}/promotion/saya', '/kos/{kosId}/promotion/history');
Route::permanentRedirect('/kos/{kosId}/ulasan', '/kos/{kosId}/reviews');

Route::get('/properties/{kosId}/my-tenancy/requests/create', [TenancyController::class, 'myTenancyPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}');

Route::get('/properties/{kosId}/my-tenancy/bills/{invoiceId}', [\App\Http\Controllers\TenancyController::class, 'myTenancyPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->where('kosId', '[a-z0-9-]{1,160}')
    ->whereNumber('invoiceId');

$alihkan = static function (string $lama, string $baru): void {
    Route::get($lama.'/{sisa?}', static function (\Illuminate\Http\Request $request, string $sisa = '') use ($baru) {
        $query = $request->getQueryString();

        return redirect($baru.($sisa === '' ? '' : '/'.$sisa).($query ? '?'.$query : ''));
    })->where('sisa', '.*');
};
$alihkan('/kos', '/properties');
$alihkan('/admin/kos', '/admin/properties');
$alihkan('/admin/kos-requests', '/admin/property-applications');

Route::get('/cari', static fn (\Illuminate\Http\Request $request) => redirect('/search'.($request->getQueryString() ? '?'.$request->getQueryString() : '')));
Route::get('/properties/{kosId}/{sisa}', static function (string $kosId, string $sisa) {
    $baru = ['pembayaran' => 'payments', 'keringanan' => 'adjustment', 'tunai' => 'cash', 'akhiri' => 'end', 'ulasan' => 'reviews', 'tipe' => 'types', 'saya' => 'history', 'tagihan' => 'bills', 'ajuan' => 'requests', 'privasi' => 'privacy', 'buat' => 'create'];

    return redirect('/properties/'.$kosId.'/'.implode('/', array_map(static fn (string $bagian): string => $baru[$bagian] ?? $bagian, explode('/', $sisa))));
})->where('sisa', '(?:[a-z0-9-]+/)*(?:pembayaran|keringanan|tunai|akhiri|ulasan|tipe|saya|tagihan|ajuan|privasi|buat)(?:/[0-9]+)?');

Route::middleware(['auth', 'verified', 'throttle:60,1'])->controller(\App\Http\Controllers\CalendarController::class)->group(function () {
    Route::get('calendar', 'index');
    Route::get('calendar/create', 'create');
    Route::post('calendar', 'store');
    Route::get('calendar/{id}', 'show')->whereNumber('id');
    Route::get('calendar/{id}/edit', 'edit')->whereNumber('id');
    Route::put('calendar/{id}', 'update')->whereNumber('id');
    Route::delete('calendar/{id}', 'destroy')->whereNumber('id');
});


Route::middleware(['auth', 'verified', 'throttle:60,1'])->group(function () {
    Route::get('/properties/{kosId}/reports', [\App\Http\Controllers\ReportController::class, 'index'])->where('kosId', '[a-z0-9-]{1,160}');
    Route::get('/properties/{kosId}/reports/create', [\App\Http\Controllers\ReportController::class, 'form'])->where('kosId', '[a-z0-9-]{1,160}');
    Route::get('/properties/{kosId}/reports/{reportId}', [\App\Http\Controllers\ReportController::class, 'show'])->where('kosId', '[a-z0-9-]{1,160}')->whereNumber('reportId');
});

Route::middleware(['auth', 'throttle:120,1'])->prefix('api/kos/{kosId}')->group(function () {
    Route::post('reports', [\App\Http\Controllers\ReportController::class, 'store'])->whereNumber('kosId');
    Route::post('reports/{reportId}/replies', [\App\Http\Controllers\ReportController::class, 'reply'])->whereNumber('kosId')->whereNumber('reportId');
    Route::post('reports/{reportId}/done', [\App\Http\Controllers\ReportController::class, 'done'])->whereNumber('kosId')->whereNumber('reportId');
    Route::get('reports/files/{fileId}', [\App\Http\Controllers\ReportController::class, 'file'])->whereNumber('kosId')->whereNumber('fileId');
    Route::get('payments/{paymentId}/receipt', [\App\Http\Controllers\ReceiptController::class, 'show'])->whereNumber('kosId')->whereNumber('paymentId');
});

if (app()->environment('local')) {
    Route::get('/preview/email', fn () => new \App\Mail\DueReminderMail('Jatuh tempo 3 hari lagi', 'Budi', 'Kos Contoh', 'Tagihan Januari 2027, jatuh tempo 5 Januari 2027.'));
    Route::get('/preview/receipt', function () {
        $data = (object) ['resident' => 'Budi', 'room' => 'A1', 'kos' => 'Kos Contoh', 'address' => 'Jl. Melati 1', 'city' => 'Jakarta', 'period' => '2027-01-01', 'invoice_amount' => 1500000, 'reduced' => 0, 'paid_before' => 0, 'due_date' => '2027-01-05', 'resident_email' => 'budi@contoh.com', 'resident_phone' => '0812 0000 0000', 'receiver_email' => 'sari@contoh.com', 'receiver_phone' => '0813 0000 0000', 'method' => 'cash', 'amount' => 1500000, 'confirmed_at' => now(), 'created_at' => now(), 'receiver' => 'Ibu Sari'];
        $pdf = new \Dompdf\Dompdf;
        $pdf->loadHtml(view('pdf.receipt', ['data' => $data, 'number' => 'KW-001-000001'])->render());
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="sample-receipt.pdf"']);
    });
}
