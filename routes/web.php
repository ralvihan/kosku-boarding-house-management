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
    Route::put('admin/promotion-settings', [PromotionController::class, 'updateAdminSettings']);
    Route::get('admin/promotions/{promotionId}/proof', [PromotionController::class, 'proof'])
        ->whereNumber('promotionId');
    Route::post('admin/promotions/{promotionId}/decide', [PromotionController::class, 'decide'])
        ->whereNumber('promotionId');
});

Route::middleware(['auth', 'verified', 'throttle:10,1'])->group(function () {
    Route::post('api/kos/{kosId}/promotion', [PromotionController::class, 'submit'])
        ->whereNumber('kosId');
});

Route::post('api/me/avatar', [AvatarController::class, 'upload'])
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
    Route::get('/admin/kos-requests', [KosRegistrationController::class, 'adminPage']);
    Route::get('/admin/kos', [KosRegistrationController::class, 'adminKosPage']);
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

Route::get('/kos/{kosId}/rooms', [RoomManagementController::class, 'page'])
    ->middleware(['auth', 'throttle:60,1'])
    ->whereNumber('kosId');
Route::get('/kos/{kosId}/dashboard', [KosManagementController::class, 'dashboardPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->whereNumber('kosId');
Route::get('/kos/{kosId}/promotion', [PromotionController::class, 'ownerPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->whereNumber('kosId');
Route::get('/admin/promotions', [PromotionController::class, 'adminPage'])
    ->middleware(['auth', 'verified', 'admin.two-factor', 'throttle:60,1']);
Route::get('/kos/{kosId}/settings', [KosManagementController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->whereNumber('kosId');
Route::get('/kos/{kosId}/members', [KosManagementController::class, 'membersPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->whereNumber('kosId');

Route::get('/kos/{kosId}/tenancies', [TenancyController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->whereNumber('kosId');
Route::get('/kos/{kosId}/residents', [TenancyController::class, 'residentsPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->whereNumber('kosId');
Route::get('/kos/{kosId}/my-tenancy', [TenancyController::class, 'myTenancyPage'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->whereNumber('kosId');
Route::get('/kos/{kosId}/approvals', [TenancyRequestController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->whereNumber('kosId');
Route::get('/kos/{kosId}/announcements', [AnnouncementController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->whereNumber('kosId');
Route::get('/kos/{kosId}/billing', [BillingController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->whereNumber('kosId');
Route::get('/kos/{kosId}/chat', [ChatController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1'])
    ->whereNumber('kosId');
Route::get('/notifications', [NotificationController::class, 'page'])
    ->middleware(['auth', 'verified', 'throttle:60,1']);

Route::get('/k/{slug}', [PublicKosController::class, 'page'])
    ->where('slug', '[a-z0-9-]{1,160}');

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', KosDashboardController::class)->name('dashboard');
});

// Legacy URL compatibility. These routes keep old bookmarks working while
// all application traffic is served by Laravel.
Route::middleware(['auth'])->group(function () {
    Route::redirect('/app', '/dashboard')->name('legacy.app');
    Route::redirect('/profile', '/settings/profile')->name('legacy.profile');
    Route::redirect('/admin', '/admin/kos-requests')->name('legacy.admin');

    Route::get('/kos/{kosId}/tenants', fn (int $kosId) => redirect("/kos/{$kosId}/tenancies"))
        ->whereNumber('kosId');
    Route::get('/kos/{kosId}/invoices', fn (int $kosId) => redirect("/kos/{$kosId}/billing"))
        ->whereNumber('kosId');
    Route::get('/kos/{kosId}/me', fn (int $kosId) => redirect("/kos/{$kosId}/my-tenancy"))
        ->whereNumber('kosId');
});

require __DIR__.'/settings.php';
