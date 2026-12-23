<?php

use App\Http\Controllers\Api\AccommodationReservationController;
use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\StatisticsController;
use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\AudioItemController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\CmsAuditController;
use App\Http\Controllers\Api\UpcomingPilgrimageController;
use App\Http\Controllers\Api\ClientAuthController;
use App\Http\Controllers\Api\CommunityController;
use App\Http\Controllers\Api\ContactMessageController;
use App\Http\Controllers\Api\ContentChangeController;
use App\Http\Controllers\Api\SystemController;
use App\Http\Controllers\Api\FacilityController;
use App\Http\Controllers\Api\MassScheduleController;
use App\Http\Controllers\Api\MaryMessageController;
use App\Http\Controllers\Api\MediaController;
use App\Http\Controllers\Api\NewsPostController;
use App\Http\Controllers\Api\OfficialPrayerController;
use App\Http\Controllers\Api\PageSectionController;
use App\Http\Controllers\Api\PastoralTeamController;
use App\Http\Controllers\Api\PasswordController;
use App\Http\Controllers\Api\PilgrimEnquiryController;
use App\Http\Controllers\Api\PilgrimageServiceController;
use App\Http\Controllers\Api\SacredPlaceController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\ShrineProjectController;
use App\Http\Controllers\Api\SpiritualBookController;
use App\Http\Controllers\Api\TestimonialController;
use App\Http\Controllers\Api\TravelRouteController;
use App\Http\Controllers\Api\VideoController;
use App\Http\Controllers\Api\VisionaryController;
use App\Http\Controllers\Api\I18nController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\DeputyController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
Route::get('/user', [AuthController::class, 'user'])->middleware('auth:sanctum');

Route::post('/password/forgot', [PasswordController::class, 'forgot']);
Route::post('/password/reset', [PasswordController::class, 'reset']);

Route::post('/client/register', [ClientAuthController::class, 'register']);
Route::post('/client/login', [ClientAuthController::class, 'login']);

Route::get('/settings', [SettingController::class, 'index']);
Route::get('/settings/{key}', [SettingController::class, 'show']);
Route::get('/i18n', [I18nController::class, 'show']);

Route::get('/pilgrimage-services', [PilgrimageServiceController::class, 'index']);
Route::get('/pilgrimage-services/{slug}', [PilgrimageServiceController::class, 'show']);

Route::get('/facilities', [FacilityController::class, 'index']);
Route::get('/facilities/{slug}', [FacilityController::class, 'show']);

Route::get('/news', [NewsPostController::class, 'index']);
Route::get('/news/{slug}', [NewsPostController::class, 'show']);

Route::get('/announcements', [AnnouncementController::class, 'index']);
Route::get('/announcements/{slug}', [AnnouncementController::class, 'show']);
Route::post('/track', [StatisticsController::class, 'track'])->middleware('throttle:120,1');

Route::get('/activities', [ActivityController::class, 'index']);
Route::get('/activities/{slug}', [ActivityController::class, 'show']);

Route::get('/upcoming-pilgrimages', [UpcomingPilgrimageController::class, 'index']);
Route::get('/upcoming-pilgrimages/{slug}', [UpcomingPilgrimageController::class, 'show']);

Route::get('/mass-schedules', [MassScheduleController::class, 'index']);
Route::get('/testimonials', [TestimonialController::class, 'index']);
Route::get('/testimonials/{slug}', [TestimonialController::class, 'show']);
Route::get('/shrine-projects', [ShrineProjectController::class, 'index']);
Route::get('/shrine-projects/{slug}', [ShrineProjectController::class, 'show']);
Route::get('/sacred-places', [SacredPlaceController::class, 'index']);
Route::get('/sacred-places/{slug}', [SacredPlaceController::class, 'show']);
Route::get('/pastoral-team', [PastoralTeamController::class, 'index']);
Route::get('/pastoral-team/{slug}', [PastoralTeamController::class, 'show']);
Route::get('/communities', [CommunityController::class, 'index']);
Route::get('/communities/{slug}', [CommunityController::class, 'show']);
Route::get('/visionaries', [VisionaryController::class, 'index']);
Route::get('/visionaries/{slug}', [VisionaryController::class, 'show']);
Route::get('/mary-messages', [MaryMessageController::class, 'index']);
Route::get('/mary-messages/{maryMessage}', [MaryMessageController::class, 'show']);
Route::get('/travel-routes', [TravelRouteController::class, 'index']);
Route::get('/travel-routes/{travelRoute}', [TravelRouteController::class, 'show']);
Route::get('/official-prayers', [OfficialPrayerController::class, 'index']);
Route::get('/spiritual-books', [SpiritualBookController::class, 'index']);
Route::get('/spiritual-books/{slug}', [SpiritualBookController::class, 'show']);
Route::get('/audio-items', [AudioItemController::class, 'index']);
Route::get('/audio-items/{slug}', [AudioItemController::class, 'show']);

Route::get('/pages', [PageSectionController::class, 'index']);
Route::get('/pages/{key}', [PageSectionController::class, 'show']);

Route::get('/gallery', [MediaController::class, 'gallery']);
Route::get('/videos', [VideoController::class, 'index']);
Route::get('/videos/{slug}', [VideoController::class, 'show']);

Route::post('/contact', [ContactMessageController::class, 'store'])->middleware(['spam', 'throttle:10,1']);
Route::post('/accommodation-reservations', [AccommodationReservationController::class, 'store'])->middleware(['spam', 'throttle:10,1']);
Route::post('/pilgrim-enquiries', [PilgrimEnquiryController::class, 'store'])->middleware(['spam', 'throttle:10,1']);

Route::middleware(['auth:sanctum'])->group(function () {
    Route::post('/password/change', [PasswordController::class, 'change']);
});

Route::middleware(['auth:sanctum', 'client'])->prefix('client')->group(function () {
    Route::get('/pilgrim-enquiries', [PilgrimEnquiryController::class, 'clientIndex']);
    Route::post('/pilgrim-enquiries', [PilgrimEnquiryController::class, 'clientStore']);
    Route::get('/pilgrim-enquiries/{pilgrimEnquiry}', [PilgrimEnquiryController::class, 'clientShow']);
    Route::post('/pilgrim-enquiries/{pilgrimEnquiry}/messages', [PilgrimEnquiryController::class, 'clientReply']);
    Route::post('/pilgrim-enquiries/{pilgrimEnquiry}/documents', [PilgrimEnquiryController::class, 'uploadDocument']);
});

Route::get('/health', [SystemController::class, 'health']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/deputies', [DeputyController::class, 'index']);
    Route::post('/deputies', [DeputyController::class, 'store']);
    Route::delete('/deputies/{user}', [DeputyController::class, 'destroy']);
});

Route::middleware(['auth:sanctum', 'super_admin', 'workflow'])->group(function () {
    Route::get('/content-changes', [ContentChangeController::class, 'index']);
    Route::get('/content-changes/count', [ContentChangeController::class, 'count']);
    Route::post('/content-changes/{contentChange}/approve', [ContentChangeController::class, 'approve']);
    Route::post('/content-changes/{contentChange}/return', [ContentChangeController::class, 'sendBack']);
    Route::post('/content-changes/{contentChange}/withdraw', [ContentChangeController::class, 'withdraw']);
    Route::post('/content-changes/{contentChange}/restore', [ContentChangeController::class, 'restore']);
    Route::get('/translation-status', [ContentChangeController::class, 'translations']);
    Route::post('/translation-status/confirm', [ContentChangeController::class, 'confirmTranslation']);
    Route::post('/translation-status/ai-draft', [ContentChangeController::class, 'aiDraft'])->middleware('throttle:60,1');
    Route::get('/translation-glossary', [ContentChangeController::class, 'glossary']);
    Route::put('/translation-glossary', [ContentChangeController::class, 'saveGlossary']);
    Route::get('/form-routing', [SystemController::class, 'routing']);
    Route::put('/form-routing', [SystemController::class, 'updateRouting']);

    Route::put('/settings', [SettingController::class, 'update']);
    Route::put('/i18n', [I18nController::class, 'update']);

    Route::post('/pilgrimage-services', [PilgrimageServiceController::class, 'store']);
    Route::put('/pilgrimage-services/{pilgrimageService}', [PilgrimageServiceController::class, 'update']);
    Route::delete('/pilgrimage-services/{pilgrimageService}', [PilgrimageServiceController::class, 'destroy']);

    Route::get('/accommodation-reservations', [AccommodationReservationController::class, 'index']);

    Route::post('/facilities', [FacilityController::class, 'store']);
    Route::put('/facilities/{facility}', [FacilityController::class, 'update']);
    Route::delete('/facilities/{facility}', [FacilityController::class, 'destroy']);

    Route::post('/news', [NewsPostController::class, 'store']);
    Route::put('/news/{newsPost}', [NewsPostController::class, 'update']);
    Route::delete('/news/{newsPost}', [NewsPostController::class, 'destroy']);

    Route::post('/announcements', [AnnouncementController::class, 'store']);
    Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update']);
    Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy']);

    Route::get('/statistics', [StatisticsController::class, 'summary']);
    Route::post('/ai/read-poster', [AnnouncementController::class, 'readText'])->middleware('throttle:20,1');

    Route::post('/activities', [ActivityController::class, 'store']);
    Route::put('/activities/{activity}', [ActivityController::class, 'update']);
    Route::delete('/activities/{activity}', [ActivityController::class, 'destroy']);

    Route::post('/upcoming-pilgrimages', [UpcomingPilgrimageController::class, 'store']);
    Route::put('/upcoming-pilgrimages/{upcomingPilgrimage}/archives', [UpcomingPilgrimageController::class, 'updateArchives']);
    Route::put('/upcoming-pilgrimages/{upcomingPilgrimage}', [UpcomingPilgrimageController::class, 'update']);
    Route::delete('/upcoming-pilgrimages/{upcomingPilgrimage}', [UpcomingPilgrimageController::class, 'destroy']);

    Route::post('/mass-schedules', [MassScheduleController::class, 'store']);
    Route::put('/mass-schedules/{massSchedule}', [MassScheduleController::class, 'update']);
    Route::delete('/mass-schedules/{massSchedule}', [MassScheduleController::class, 'destroy']);

    Route::post('/testimonials', [TestimonialController::class, 'store']);
    Route::put('/testimonials/{testimonial}', [TestimonialController::class, 'update']);
    Route::delete('/testimonials/{testimonial}', [TestimonialController::class, 'destroy']);

    Route::post('/shrine-projects', [ShrineProjectController::class, 'store']);
    Route::put('/shrine-projects/{shrineProject}', [ShrineProjectController::class, 'update']);
    Route::delete('/shrine-projects/{shrineProject}', [ShrineProjectController::class, 'destroy']);

    Route::post('/sacred-places', [SacredPlaceController::class, 'store']);
    Route::put('/sacred-places/{sacredPlace}', [SacredPlaceController::class, 'update']);
    Route::delete('/sacred-places/{sacredPlace}', [SacredPlaceController::class, 'destroy']);

    Route::put('/pastoral-team/reorder', [PastoralTeamController::class, 'reorder']);
    Route::post('/pastoral-team', [PastoralTeamController::class, 'store']);
    Route::put('/pastoral-team/{pastoralTeamMember}', [PastoralTeamController::class, 'update']);
    Route::delete('/pastoral-team/{pastoralTeamMember}', [PastoralTeamController::class, 'destroy']);

    Route::post('/communities', [CommunityController::class, 'store']);
    Route::put('/communities/{community}', [CommunityController::class, 'update']);
    Route::delete('/communities/{community}', [CommunityController::class, 'destroy']);

    Route::post('/visionaries', [VisionaryController::class, 'store']);
    Route::put('/visionaries/{visionary}', [VisionaryController::class, 'update']);
    Route::delete('/visionaries/{visionary}', [VisionaryController::class, 'destroy']);

    Route::post('/mary-messages', [MaryMessageController::class, 'store']);
    Route::put('/mary-messages/{maryMessage}', [MaryMessageController::class, 'update']);
    Route::delete('/mary-messages/{maryMessage}', [MaryMessageController::class, 'destroy']);

    Route::post('/travel-routes', [TravelRouteController::class, 'store']);
    Route::put('/travel-routes/{travelRoute}', [TravelRouteController::class, 'update']);
    Route::delete('/travel-routes/{travelRoute}', [TravelRouteController::class, 'destroy']);

    Route::post('/official-prayers', [OfficialPrayerController::class, 'store']);
    Route::put('/official-prayers/{officialPrayer}', [OfficialPrayerController::class, 'update']);
    Route::delete('/official-prayers/{officialPrayer}', [OfficialPrayerController::class, 'destroy']);

    Route::post('/spiritual-books', [SpiritualBookController::class, 'store']);
    Route::put('/spiritual-books/{spiritualBook}', [SpiritualBookController::class, 'update']);
    Route::delete('/spiritual-books/{spiritualBook}', [SpiritualBookController::class, 'destroy']);

    Route::post('/audio-items', [AudioItemController::class, 'store']);
    Route::put('/audio-items/{audioItem}', [AudioItemController::class, 'update']);
    Route::delete('/audio-items/{audioItem}', [AudioItemController::class, 'destroy']);

    Route::post('/pages', [PageSectionController::class, 'store']);
    Route::put('/pages/{key}', [PageSectionController::class, 'update']);
    Route::delete('/pages/{key}', [PageSectionController::class, 'destroy']);

    Route::get('/contact-messages', [ContactMessageController::class, 'index']);
    Route::get('/contact-messages/{contactMessage}', [ContactMessageController::class, 'show']);
    Route::delete('/contact-messages/{contactMessage}', [ContactMessageController::class, 'destroy']);

    Route::get('/pilgrim-enquiries/stats', [PilgrimEnquiryController::class, 'stats']);
    Route::get('/pilgrim-enquiries', [PilgrimEnquiryController::class, 'index']);
    Route::get('/pilgrim-enquiries/{pilgrimEnquiry}', [PilgrimEnquiryController::class, 'show']);
    Route::put('/pilgrim-enquiries/{pilgrimEnquiry}', [PilgrimEnquiryController::class, 'update']);
    Route::delete('/pilgrim-enquiries/{pilgrimEnquiry}', [PilgrimEnquiryController::class, 'destroy']);
    Route::post('/pilgrim-enquiries/{pilgrimEnquiry}/messages', [PilgrimEnquiryController::class, 'reply']);
    Route::post('/pilgrim-enquiries/{pilgrimEnquiry}/documents', [PilgrimEnquiryController::class, 'uploadDocument']);

    Route::get('/media', [MediaController::class, 'index']);
    Route::get('/media/site-assets', [MediaController::class, 'siteAssets']);
    Route::get('/media/site-assets/usage', [MediaController::class, 'siteAssetUsage']);
    Route::post('/media', [MediaController::class, 'store']);
    Route::post('/media/site-assets/replace', [MediaController::class, 'replaceSiteAsset']);
    Route::post('/media/site-assets/delete', [MediaController::class, 'destroySiteAsset']);
    Route::post('/media/site-assets/delete-all', [MediaController::class, 'destroyAllSiteAssets']);
    Route::get('/media/{media}/usage', [MediaController::class, 'usage']);
    Route::post('/media/{media}/replace', [MediaController::class, 'replace']);
    Route::put('/media/reorder', [MediaController::class, 'reorder']);
    Route::put('/media/{media}', [MediaController::class, 'update']);
    Route::delete('/media/{media}', [MediaController::class, 'destroy']);

    Route::post('/videos', [VideoController::class, 'store']);
    Route::put('/videos/reorder', [VideoController::class, 'reorder']);
    Route::put('/videos/{video}', [VideoController::class, 'update']);
    Route::delete('/videos/{video}', [VideoController::class, 'destroy']);

    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::put('/users/{user}', [UserController::class, 'update']);
    Route::delete('/users/{user}', [UserController::class, 'destroy']);

    Route::get('/cms-audit', [CmsAuditController::class, 'show']);
    Route::get('/backup/status', [BackupController::class, 'status']);
    Route::get('/backup/export', [BackupController::class, 'export']);
    Route::post('/backup/import', [BackupController::class, 'import']);
});
