<?php

use App\Http\Controllers\Admin\AgencyController as AdminAgencyController;
use App\Http\Controllers\Admin\ApprovalController as AdminApprovalController;
use App\Http\Controllers\Admin\BillingController as AdminBillingController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\EnquiryController as AdminEnquiryController;
use App\Http\Controllers\Admin\FunnelController;
use App\Http\Controllers\Admin\PortalDirectoryController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\PrivacyRequestController as AdminPrivacyRequestController;
use App\Http\Controllers\Admin\PromoCodeController as AdminPromoCodeController;
use App\Http\Controllers\Admin\StudioController as AdminStudioController;
use App\Http\Controllers\Agency\ApiPartnersController;
use App\Http\Controllers\Agency\ApprovalController as AgencyApprovalController;
use App\Http\Controllers\Agency\BillingController;
use App\Http\Controllers\Agency\ContactsController;
use App\Http\Controllers\Agency\ListingImportController;
use App\Http\Controllers\Agency\PackageController;
use App\Http\Controllers\Agency\PaymentsController;
use App\Http\Controllers\Agency\PromoCodeController as AgencyPromoCodeController;
use App\Http\Controllers\Agency\SetupController;
use App\Http\Controllers\Agency\StudioController as AgencyStudioController;
use App\Http\Controllers\Agency\SwitchAgencyController;
use App\Http\Controllers\Agency\TeamController;
use App\Http\Controllers\Areas\AgencyHomeController;
use App\Http\Controllers\Areas\AgentHomeController;
use App\Http\Controllers\Areas\BuyerHomeController;
use App\Http\Controllers\Areas\HomeController;
use App\Http\Controllers\Areas\SellerHomeController;
use App\Http\Controllers\Feeds\ReaxmlFeedController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\InspectionPublicController;
use App\Http\Controllers\InspectionsController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\OfferPublicController;
use App\Http\Controllers\OffersController;
use App\Http\Controllers\Platform\EnquiryController as PlatformEnquiryController;
use App\Http\Controllers\Platform\JoinController;
use App\Http\Controllers\Platform\PageController;
use App\Http\Controllers\PortalsController;
use App\Http\Controllers\Seller\CheckoutController as SellerCheckoutController;
use App\Http\Controllers\Seller\StudioController as SellerStudioController;
use App\Http\Controllers\Seller\SubmitListingController;
use App\Http\Controllers\SiteFilesController;
use App\Http\Controllers\SiteHomeController;
use App\Http\Controllers\SreConnectController;
use App\Http\Controllers\Storefront\AddressController;
use App\Http\Controllers\Storefront\AssistantChatController;
use App\Http\Controllers\Storefront\BuyerAlertController;
use App\Http\Controllers\Storefront\EstimateController;
use App\Http\Controllers\Storefront\GuideController;
use App\Http\Controllers\Storefront\ListingPhotoController;
use App\Http\Controllers\Storefront\OfferFormController;
use App\Http\Controllers\Storefront\PropertyController;
use App\Http\Controllers\Storefront\StorefrontPageController;
use App\Http\Controllers\Storefront\SuburbPageController;
use App\Http\Controllers\Storefront\TrackController;
use App\Http\Controllers\StorefrontEditorController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\UnsubscribeController;
use App\Http\Controllers\Webhooks\DomainEnquiryController;
use App\Http\Controllers\Webhooks\InboundEmailController;
use App\Http\Controllers\Webhooks\TwilioController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// "/" is the agency landing page on the platform domain and the storefront home page on a
// storefront's domain (see IdentifyStorefront). Legal pages are served on both.
Route::get('/', SiteHomeController::class)->name('home');
Route::controller(PageController::class)->group(function () {
    Route::get('privacy', 'privacy')->name('legal.privacy');
    Route::get('terms', 'terms')->name('legal.terms');
    Route::get('collection-notice', 'collectionNotice')->name('legal.collection');
});

// Storefronts only: free price estimate and "track my property".
Route::middleware('site:storefront')->group(function () {
    Route::get('address-suggestions', AddressController::class)->middleware('throttle:address-lookup')->name('address.suggest');
    Route::get('estimate', [EstimateController::class, 'create'])->name('estimate.create');
    Route::post('estimate', [EstimateController::class, 'store'])->middleware('throttle:estimates')->name('estimate.store');
    Route::get('estimate/{estimate}', [EstimateController::class, 'show'])->name('estimate.show');
    Route::post('estimate/{estimate}/track', [TrackController::class, 'store'])->middleware('throttle:public-forms')->name('track.store');
    Route::get('track/{token}/confirm', [TrackController::class, 'confirm'])->name('track.confirm');
    Route::get('track/{token}/stop', [TrackController::class, 'stop'])->name('track.stop');

    Route::get('buyer-alerts', [BuyerAlertController::class, 'create'])->name('buyer-alerts.create');
    Route::post('buyer-alerts', [BuyerAlertController::class, 'store'])->middleware('throttle:public-forms')->name('buyer-alerts.store');
    Route::get('buyer-alerts/{token}/confirm', [BuyerAlertController::class, 'confirm'])->name('buyer-alerts.confirm');
    Route::get('buyer-alerts/{token}/stop', [BuyerAlertController::class, 'stop'])->name('buyer-alerts.stop');
    Route::get('suburb-suggestions', [BuyerAlertController::class, 'suburbs'])->middleware('throttle:address-lookup')->name('suburbs.suggest');

    Route::get('our-team', [StorefrontPageController::class, 'team'])->name('storefront.team');
    Route::get('about-us', [StorefrontPageController::class, 'about'])->name('storefront.about');
    Route::get('contact-us', [StorefrontPageController::class, 'contact'])->name('storefront.contact');
    Route::post('contact-us', [StorefrontPageController::class, 'contactStore'])->middleware('throttle:public-forms')->name('storefront.contact.store');
    Route::get('properties', [PropertyController::class, 'index'])->name('properties.index');
    Route::get('property/{slug}', [PropertyController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('properties.show');
    Route::post('property/{slug}/enquiries', [PropertyController::class, 'enquire'])->where('slug', '[a-z0-9-]+')->middleware('throttle:public-forms')->name('properties.enquire');
    Route::post('property/{slug}/inspections/{inspection}/book', [PropertyController::class, 'book'])->where('slug', '[a-z0-9-]+')->whereNumber('inspection')->middleware('throttle:public-forms')->name('properties.book');
    Route::post('property/{slug}/inspection-code', [PropertyController::class, 'inspectionCode'])->where('slug', '[a-z0-9-]+')->middleware('throttle:5,10')->name('properties.inspection-code');
    Route::post('property/{slug}/inspection-requests', [PropertyController::class, 'requestInspection'])->where('slug', '[a-z0-9-]+')->middleware('throttle:public-forms')->name('properties.inspection-request');
    Route::get('property/{slug}/offer', [OfferFormController::class, 'create'])->where('slug', '[a-z0-9-]+')->name('properties.offer');
    Route::post('property/{slug}/offer-code', [OfferFormController::class, 'code'])->where('slug', '[a-z0-9-]+')->middleware('throttle:5,10')->name('properties.offer-code');
    Route::post('property/{slug}/offers', [OfferFormController::class, 'store'])->where('slug', '[a-z0-9-]+')->middleware('throttle:public-forms')->name('properties.offers.store');
    Route::post('property/{slug}/assistant', [AssistantChatController::class, 'start'])->where('slug', '[a-z0-9-]+')->middleware('throttle:public-forms')->name('properties.assistant.start');
    Route::get('property/{slug}/assistant/{token}', [AssistantChatController::class, 'show'])->where(['slug' => '[a-z0-9-]+', 'token' => '[a-z0-9]{24}'])->middleware('throttle:120,1')->name('properties.assistant.show');
    Route::post('property/{slug}/assistant/{token}', [AssistantChatController::class, 'message'])->where(['slug' => '[a-z0-9-]+', 'token' => '[a-z0-9]{24}'])->middleware('throttle:20,1')->name('properties.assistant.message');
    Route::delete('property/{slug}/assistant/{token}', [AssistantChatController::class, 'destroy'])->where(['slug' => '[a-z0-9-]+', 'token' => '[a-z0-9]{24}'])->middleware('throttle:10,1')->name('properties.assistant.destroy');
    Route::get('listing-share/{listing}.jpg', [ListingPhotoController::class, 'share'])->where('listing', '[0-9a-z]{26}')->name('listing-share.show');
    Route::get('listing-photos/{listing}/{media}/{file}', ListingPhotoController::class)->where(['listing' => '[0-9a-z]{26}', 'media' => '[0-9]+', 'file' => '(thumb|medium|large)\.jpg|file\.pdf'])->name('listing-photos.show');

    Route::get('guides', [GuideController::class, 'index'])->name('guides.index');
    Route::get('guides/selling-privately-in-{state}', [GuideController::class, 'show'])->where('state', '[a-zA-Z]{2,3}')->name('guides.show');
    Route::get('sell-privately/{state}/{slug}', SuburbPageController::class)->where(['state' => '[a-z]{2,3}', 'slug' => '[a-z0-9-]+'])->name('suburbs.page');
});

// Soldly for agencies only.
Route::middleware('site:platform')->group(function () {
    Route::controller(PageController::class)->group(function () {
        Route::get('about', 'about')->name('about');
        Route::get('help', 'help')->name('help');
        Route::get('developers', 'developers')->name('developers');
        Route::get('contact', 'contact')->name('contact');
    });
    Route::get('demo', [PlatformEnquiryController::class, 'demo'])->name('demo');
    Route::post('enquiries', [PlatformEnquiryController::class, 'store'])->middleware('throttle:public-forms')->name('enquiries.store');

    // Agency sign-up: free trial, no card.
    Route::get('agencies/join', [JoinController::class, 'create'])->name('agencies.join');
    Route::post('agencies/join', [JoinController::class, 'store'])->middleware('throttle:public-forms')->name('agencies.join.store');
    Route::get('agencies/abn', [JoinController::class, 'abn'])->middleware('throttle:address-lookup')->name('agencies.abn');

    // Team invitations.
    Route::get('invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
    Route::post('invitations/{token}/accept', [InvitationController::class, 'accept'])->middleware('auth')->name('invitations.accept');
    Route::post('invitations/{token}/register', [InvitationController::class, 'register'])->middleware(['guest', 'throttle:public-forms'])->name('invitations.register');
});

Route::get('health', HealthController::class)->name('health');
Route::get('robots.txt', [SiteFilesController::class, 'robots'])->name('robots');
Route::get('sitemap.xml', [SiteFilesController::class, 'sitemap'])->name('sitemap');
Route::get('llms.txt', [SiteFilesController::class, 'llms'])->name('llms');
Route::get('feeds/reaxml/{token}.xml', ReaxmlFeedController::class)->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1')->name('feeds.reaxml');
Route::post('webhooks/stripe', StripeWebhookController::class)->middleware('site:platform')->name('webhooks.stripe');
Route::controller(InspectionPublicController::class)->middleware('throttle:public-forms')->group(function () {
    Route::get('check-in/{token}', 'checkIn')->where('token', '[a-z0-9]{24}')->name('inspections.check-in');
    Route::post('check-in/{token}', 'checkInStore')->where('token', '[a-z0-9]{24}')->name('inspections.check-in.store');
    Route::get('inspection-bookings/{token}.ics', 'calendar')->where('token', '[A-Za-z0-9]{40}')->name('inspections.booking.ics');
    Route::get('inspection-bookings/{token}', 'booking')->where('token', '[A-Za-z0-9]{40}')->name('inspections.booking');
    Route::post('inspection-bookings/{token}/cancel', 'cancel')->where('token', '[A-Za-z0-9]{40}')->name('inspections.booking.cancel');
    Route::get('inspection-feedback/{token}', 'feedback')->where('token', '[A-Za-z0-9]{40}')->name('inspections.feedback');
    Route::post('inspection-feedback/{token}', 'feedbackStore')->where('token', '[A-Za-z0-9]{40}')->name('inspections.feedback.store');
    Route::get('inspection-share/{token}', 'share')->where('token', '[A-Za-z0-9]{40}')->name('inspections.share');
    Route::get('inspection-reports/{listing}', 'report')->where('listing', '[0-9a-z]{26}')->middleware('signed')->name('inspections.report.public');
});
Route::get('offers/{token}', [OfferPublicController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('offers.public.show');
Route::controller(OfferPublicController::class)->middleware('throttle:public-forms')->group(function () {
    Route::post('offers/{token}', 'update')->where('token', '[A-Za-z0-9]{40}')->name('offers.public.update');
    Route::post('offers/{token}/withdraw', 'withdraw')->where('token', '[A-Za-z0-9]{40}')->name('offers.public.withdraw');
    Route::post('offers/{token}/confirm', 'confirm')->where('token', '[A-Za-z0-9]{40}')->name('offers.public.confirm');
});
Route::post('webhooks/twilio/messages', [TwilioController::class, 'message'])->middleware(['site:platform', 'throttle:600,1'])->name('webhooks.twilio.messages');
Route::post('webhooks/twilio/status', [TwilioController::class, 'status'])->middleware(['site:platform', 'throttle:1200,1'])->name('webhooks.twilio.status');
Route::post('webhooks/inbound/email', InboundEmailController::class)->middleware(['site:platform', 'throttle:600,1'])->name('webhooks.inbound.email');
Route::post('webhooks/portals/domain/{token}', DomainEnquiryController::class)->middleware(['site:platform', 'throttle:120,1'])->name('webhooks.domain');
Route::get('media/{path}', MediaController::class)->where('path', '.*')->middleware('signed')->name('media.show');
Route::get('email/unsubscribe/{user}', UnsubscribeController::class)->middleware('signed')->name('email.unsubscribe');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', HomeController::class)->name('dashboard');

    Route::post('agencies/{agency}/switch', SwitchAgencyController::class)->name('agencies.switch');
    Route::get('invoices/{invoice}/pdf', InvoiceController::class)->name('invoices.pdf');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('seller', SellerHomeController::class)->middleware('area:seller')->name('seller.home');
    Route::middleware('area:seller')->prefix('seller')->name('seller.')->group(function () {
        Route::get('listings/{listing}/package', [SellerCheckoutController::class, 'show'])->name('package');
        Route::post('listings/{listing}/checkout', [SellerCheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout');
        Route::post('listings/{listing}/quote', [SellerCheckoutController::class, 'quote'])->middleware('throttle:checkout')->name('quote');
        Route::get('orders/{order}', [SellerCheckoutController::class, 'order'])->name('order');
        Route::get('receipts', [SellerCheckoutController::class, 'receipts'])->name('receipts');
        Route::get('inbox', [InboxController::class, 'index'])->defaults('area', 'seller')->name('inbox.index');
        Route::get('inspections', [InspectionsController::class, 'index'])->defaults('area', 'seller')->name('inspections.index');
        Route::get('listings/{listing}/inspection-report', [InspectionsController::class, 'report'])->defaults('area', 'seller')->where('listing', '[0-9a-z]{26}')->name('inspections.report');
        Route::post('listings/{listing}/inspection-report/share', [InspectionsController::class, 'shareReport'])->defaults('area', 'seller')->where('listing', '[0-9a-z]{26}')->middleware('throttle:10,1')->name('inspections.report.share');
        Route::post('inspections', [InspectionsController::class, 'store'])->defaults('area', 'seller')->middleware('throttle:30,1')->name('inspections.store');
        Route::get('inspections/{inspection}', [InspectionsController::class, 'show'])->defaults('area', 'seller')->whereNumber('inspection')->name('inspections.show');
        Route::patch('inspections/{inspection}', [InspectionsController::class, 'update'])->defaults('area', 'seller')->whereNumber('inspection')->name('inspections.update');
        Route::post('inspections/{inspection}/check-in', [InspectionsController::class, 'checkIn'])->defaults('area', 'seller')->whereNumber('inspection')->middleware('throttle:120,1')->name('inspections.check-in');
        Route::match(['get', 'post'], 'inspections/{inspection}/kiosk', [InspectionsController::class, 'kiosk'])->defaults('area', 'seller')->whereNumber('inspection')->name('inspections.kiosk');
        Route::post('inspections/{inspection}/kiosk/exit', [InspectionsController::class, 'exitKiosk'])->defaults('area', 'seller')->whereNumber('inspection')->middleware('throttle:10,1')->name('inspections.kiosk.exit');
        Route::patch('inspection-attendances/{attendance}', [InspectionsController::class, 'attendance'])->defaults('area', 'seller')->name('inspections.attendance');
        Route::patch('inspection-bookings/{booking}', [InspectionsController::class, 'booking'])->defaults('area', 'seller')->name('inspections.booking');
        Route::post('inspection-requests/{inspectionRequest}/accept', [InspectionsController::class, 'acceptRequest'])->defaults('area', 'seller')->name('inspections.request.accept');
        Route::post('inspection-requests/{inspectionRequest}/decline', [InspectionsController::class, 'declineRequest'])->defaults('area', 'seller')->name('inspections.request.decline');
        Route::get('inbox/{conversation}', [InboxController::class, 'show'])->defaults('area', 'seller')->whereNumber('conversation')->name('inbox.show');
        Route::post('inbox/{conversation}/reply', [InboxController::class, 'reply'])->defaults('area', 'seller')->middleware('throttle:60,1')->name('inbox.reply');
        Route::post('inbox/{conversation}/note', [InboxController::class, 'note'])->defaults('area', 'seller')->middleware('throttle:60,1')->name('inbox.note');
        Route::patch('inbox/{conversation}', [InboxController::class, 'update'])->defaults('area', 'seller')->name('inbox.update');
        Route::post('inbox/{conversation}/take-over', [InboxController::class, 'takeOver'])->defaults('area', 'seller')->name('inbox.take-over');
        Route::get('offers', [OffersController::class, 'index'])->defaults('area', 'seller')->name('offers.index');
        Route::post('offers', [OffersController::class, 'store'])->defaults('area', 'seller')->middleware('throttle:60,1')->name('offers.store');
        Route::put('listings/{listing}/offer-settings', [OffersController::class, 'settings'])->defaults('area', 'seller')->where('listing', '[0-9a-z]{26}')->name('offers.settings');
        Route::put('assistant', [InboxController::class, 'assistant'])->defaults('area', 'seller')->name('assistant.update');
        Route::post('saved-replies', [InboxController::class, 'storeReply'])->defaults('area', 'seller')->name('saved-replies.store');
        Route::delete('saved-replies/{reply}', [InboxController::class, 'destroyReply'])->defaults('area', 'seller')->name('saved-replies.destroy');
        Route::get('socialrealestate/connect', [SreConnectController::class, 'start'])->defaults('area', 'seller')->name('sre.connect');
        Route::get('socialrealestate/callback', [SreConnectController::class, 'callback'])->defaults('area', 'seller')->name('sre.callback');
        Route::get('socialrealestate/join', [SreConnectController::class, 'join'])->defaults('area', 'seller')->name('sre.join');
        Route::delete('socialrealestate', [SreConnectController::class, 'disconnect'])->defaults('area', 'seller')->name('sre.disconnect');
        Route::get('listings/{listing}/edit', [SellerStudioController::class, 'edit'])->name('listings.edit');
        Route::post('listings/{listing}/media', [SellerStudioController::class, 'mediaStore'])->middleware('throttle:studio')->name('listings.media.store');
        Route::post('listings/{listing}/media/links', [SellerStudioController::class, 'mediaLink'])->middleware('throttle:studio')->name('listings.media.link');
        Route::put('listings/{listing}/media/order', [SellerStudioController::class, 'mediaOrder'])->middleware('throttle:studio')->name('listings.media.order');
        Route::get('listings/{listing}/media', [SellerStudioController::class, 'mediaIndex'])->name('listings.media.index');
        Route::post('listings/{listing}/media/recommended-order', [SellerStudioController::class, 'mediaRecommendedOrder'])->middleware('throttle:studio')->name('listings.media.recommended');
        Route::patch('listings/{listing}/media/{media}', [SellerStudioController::class, 'mediaUpdate'])->middleware('throttle:studio')->name('listings.media.update');
        Route::delete('listings/{listing}/media/{media}', [SellerStudioController::class, 'mediaDestroy'])->middleware('throttle:studio')->name('listings.media.destroy');
        Route::post('listings/{listing}/ai/photos', [SellerStudioController::class, 'aiPhotos'])->middleware('throttle:checkout')->name('listings.ai.photos');
        Route::post('listings/{listing}/ai/suggestions/{suggestion}', [SellerStudioController::class, 'aiAnswer'])->middleware('throttle:studio')->name('listings.ai.answer');
        Route::post('listings/{listing}/ai/write', [SellerStudioController::class, 'aiWrite'])->middleware('throttle:checkout')->name('listings.ai.write');
        Route::patch('listings/{listing}', [SellerStudioController::class, 'update'])->middleware('throttle:studio')->name('listings.update');
        Route::post('listings/{listing}/status', [SellerStudioController::class, 'changeStatus'])->middleware('throttle:studio')->name('listings.status');
        Route::get('listings/{listing}/marketing', [SellerStudioController::class, 'marketing'])->name('listings.marketing');
        Route::post('listings/{listing}/marketing', [SellerStudioController::class, 'marketingGenerate'])->middleware('throttle:checkout')->name('listings.marketing.generate');
        Route::post('listings/{listing}/submit', SubmitListingController::class)->middleware('throttle:checkout')->name('submit');
    });
    Route::get('buyer', BuyerHomeController::class)->middleware('area:buyer')->name('buyer.home');
    Route::get('agent', AgentHomeController::class)->middleware('area:agent')->name('agent.home');
    Route::middleware('area:agent')->prefix('agent')->name('agent.')->group(function () {
        Route::get('inbox', [InboxController::class, 'index'])->defaults('area', 'agent')->name('inbox.index');
        Route::get('inspections', [InspectionsController::class, 'index'])->defaults('area', 'agent')->name('inspections.index');
        Route::get('listings/{listing}/inspection-report', [InspectionsController::class, 'report'])->defaults('area', 'agent')->where('listing', '[0-9a-z]{26}')->name('inspections.report');
        Route::post('listings/{listing}/inspection-report/share', [InspectionsController::class, 'shareReport'])->defaults('area', 'agent')->where('listing', '[0-9a-z]{26}')->middleware('throttle:10,1')->name('inspections.report.share');
        Route::post('inspections', [InspectionsController::class, 'store'])->defaults('area', 'agent')->middleware('throttle:30,1')->name('inspections.store');
        Route::get('inspections/{inspection}', [InspectionsController::class, 'show'])->defaults('area', 'agent')->whereNumber('inspection')->name('inspections.show');
        Route::patch('inspections/{inspection}', [InspectionsController::class, 'update'])->defaults('area', 'agent')->whereNumber('inspection')->name('inspections.update');
        Route::post('inspections/{inspection}/check-in', [InspectionsController::class, 'checkIn'])->defaults('area', 'agent')->whereNumber('inspection')->middleware('throttle:120,1')->name('inspections.check-in');
        Route::match(['get', 'post'], 'inspections/{inspection}/kiosk', [InspectionsController::class, 'kiosk'])->defaults('area', 'agent')->whereNumber('inspection')->name('inspections.kiosk');
        Route::post('inspections/{inspection}/kiosk/exit', [InspectionsController::class, 'exitKiosk'])->defaults('area', 'agent')->whereNumber('inspection')->middleware('throttle:10,1')->name('inspections.kiosk.exit');
        Route::patch('inspection-attendances/{attendance}', [InspectionsController::class, 'attendance'])->defaults('area', 'agent')->name('inspections.attendance');
        Route::patch('inspection-bookings/{booking}', [InspectionsController::class, 'booking'])->defaults('area', 'agent')->name('inspections.booking');
        Route::post('inspection-requests/{inspectionRequest}/accept', [InspectionsController::class, 'acceptRequest'])->defaults('area', 'agent')->name('inspections.request.accept');
        Route::post('inspection-requests/{inspectionRequest}/decline', [InspectionsController::class, 'declineRequest'])->defaults('area', 'agent')->name('inspections.request.decline');
        Route::get('inbox/{conversation}', [InboxController::class, 'show'])->defaults('area', 'agent')->whereNumber('conversation')->name('inbox.show');
        Route::post('inbox/{conversation}/reply', [InboxController::class, 'reply'])->defaults('area', 'agent')->middleware('throttle:60,1')->name('inbox.reply');
        Route::post('inbox/{conversation}/note', [InboxController::class, 'note'])->defaults('area', 'agent')->middleware('throttle:60,1')->name('inbox.note');
        Route::patch('inbox/{conversation}', [InboxController::class, 'update'])->defaults('area', 'agent')->name('inbox.update');
        Route::post('inbox/{conversation}/take-over', [InboxController::class, 'takeOver'])->defaults('area', 'agent')->name('inbox.take-over');
        Route::get('offers', [OffersController::class, 'index'])->defaults('area', 'agent')->name('offers.index');
        Route::post('offers', [OffersController::class, 'store'])->defaults('area', 'agent')->middleware('throttle:60,1')->name('offers.store');
        Route::put('listings/{listing}/offer-settings', [OffersController::class, 'settings'])->defaults('area', 'agent')->where('listing', '[0-9a-z]{26}')->name('offers.settings');
        Route::put('assistant', [InboxController::class, 'assistant'])->defaults('area', 'agent')->name('assistant.update');
        Route::post('saved-replies', [InboxController::class, 'storeReply'])->defaults('area', 'agent')->name('saved-replies.store');
        Route::delete('saved-replies/{reply}', [InboxController::class, 'destroyReply'])->defaults('area', 'agent')->name('saved-replies.destroy');
    });
    Route::get('agency', AgencyHomeController::class)->middleware('area:agency')->name('agency.home');

    Route::middleware('area:agency')->prefix('agency')->name('agency.')->group(function () {
        Route::get('setup', [SetupController::class, 'show'])->name('setup');
        Route::get('inbox', [InboxController::class, 'index'])->defaults('area', 'agency')->name('inbox.index');
        Route::get('inspections', [InspectionsController::class, 'index'])->defaults('area', 'agency')->name('inspections.index');
        Route::get('listings/{listing}/inspection-report', [InspectionsController::class, 'report'])->defaults('area', 'agency')->where('listing', '[0-9a-z]{26}')->name('inspections.report');
        Route::post('listings/{listing}/inspection-report/share', [InspectionsController::class, 'shareReport'])->defaults('area', 'agency')->where('listing', '[0-9a-z]{26}')->middleware('throttle:10,1')->name('inspections.report.share');
        Route::post('inspections', [InspectionsController::class, 'store'])->defaults('area', 'agency')->middleware('throttle:30,1')->name('inspections.store');
        Route::get('inspections/{inspection}', [InspectionsController::class, 'show'])->defaults('area', 'agency')->whereNumber('inspection')->name('inspections.show');
        Route::patch('inspections/{inspection}', [InspectionsController::class, 'update'])->defaults('area', 'agency')->whereNumber('inspection')->name('inspections.update');
        Route::post('inspections/{inspection}/check-in', [InspectionsController::class, 'checkIn'])->defaults('area', 'agency')->whereNumber('inspection')->middleware('throttle:120,1')->name('inspections.check-in');
        Route::match(['get', 'post'], 'inspections/{inspection}/kiosk', [InspectionsController::class, 'kiosk'])->defaults('area', 'agency')->whereNumber('inspection')->name('inspections.kiosk');
        Route::post('inspections/{inspection}/kiosk/exit', [InspectionsController::class, 'exitKiosk'])->defaults('area', 'agency')->whereNumber('inspection')->middleware('throttle:10,1')->name('inspections.kiosk.exit');
        Route::patch('inspection-attendances/{attendance}', [InspectionsController::class, 'attendance'])->defaults('area', 'agency')->name('inspections.attendance');
        Route::patch('inspection-bookings/{booking}', [InspectionsController::class, 'booking'])->defaults('area', 'agency')->name('inspections.booking');
        Route::post('inspection-requests/{inspectionRequest}/accept', [InspectionsController::class, 'acceptRequest'])->defaults('area', 'agency')->name('inspections.request.accept');
        Route::post('inspection-requests/{inspectionRequest}/decline', [InspectionsController::class, 'declineRequest'])->defaults('area', 'agency')->name('inspections.request.decline');
        Route::get('inbox/{conversation}', [InboxController::class, 'show'])->defaults('area', 'agency')->whereNumber('conversation')->name('inbox.show');
        Route::post('inbox/{conversation}/reply', [InboxController::class, 'reply'])->defaults('area', 'agency')->middleware('throttle:60,1')->name('inbox.reply');
        Route::post('inbox/{conversation}/note', [InboxController::class, 'note'])->defaults('area', 'agency')->middleware('throttle:60,1')->name('inbox.note');
        Route::patch('inbox/{conversation}', [InboxController::class, 'update'])->defaults('area', 'agency')->name('inbox.update');
        Route::post('inbox/{conversation}/take-over', [InboxController::class, 'takeOver'])->defaults('area', 'agency')->name('inbox.take-over');
        Route::get('offers', [OffersController::class, 'index'])->defaults('area', 'agency')->name('offers.index');
        Route::post('offers', [OffersController::class, 'store'])->defaults('area', 'agency')->middleware('throttle:60,1')->name('offers.store');
        Route::put('listings/{listing}/offer-settings', [OffersController::class, 'settings'])->defaults('area', 'agency')->where('listing', '[0-9a-z]{26}')->name('offers.settings');
        Route::put('assistant', [InboxController::class, 'assistant'])->defaults('area', 'agency')->name('assistant.update');
        Route::post('saved-replies', [InboxController::class, 'storeReply'])->defaults('area', 'agency')->name('saved-replies.store');
        Route::delete('saved-replies/{reply}', [InboxController::class, 'destroyReply'])->defaults('area', 'agency')->name('saved-replies.destroy');
        Route::get('team', [TeamController::class, 'index'])->name('team');
        Route::get('listings/{listing}/edit', [AgencyStudioController::class, 'edit'])->name('listings.edit');
        Route::post('listings/{listing}/media', [AgencyStudioController::class, 'mediaStore'])->middleware('throttle:studio')->name('listings.media.store');
        Route::post('listings/{listing}/media/links', [AgencyStudioController::class, 'mediaLink'])->middleware('throttle:studio')->name('listings.media.link');
        Route::put('listings/{listing}/media/order', [AgencyStudioController::class, 'mediaOrder'])->middleware('throttle:studio')->name('listings.media.order');
        Route::get('listings/{listing}/media', [AgencyStudioController::class, 'mediaIndex'])->name('listings.media.index');
        Route::post('listings/{listing}/media/recommended-order', [AgencyStudioController::class, 'mediaRecommendedOrder'])->middleware('throttle:studio')->name('listings.media.recommended');
        Route::patch('listings/{listing}/media/{media}', [AgencyStudioController::class, 'mediaUpdate'])->middleware('throttle:studio')->name('listings.media.update');
        Route::delete('listings/{listing}/media/{media}', [AgencyStudioController::class, 'mediaDestroy'])->middleware('throttle:studio')->name('listings.media.destroy');
        Route::post('listings/{listing}/ai/photos', [AgencyStudioController::class, 'aiPhotos'])->middleware('throttle:checkout')->name('listings.ai.photos');
        Route::post('listings/{listing}/ai/suggestions/{suggestion}', [AgencyStudioController::class, 'aiAnswer'])->middleware('throttle:studio')->name('listings.ai.answer');
        Route::post('listings/{listing}/ai/write', [AgencyStudioController::class, 'aiWrite'])->middleware('throttle:checkout')->name('listings.ai.write');
        Route::patch('listings/{listing}', [AgencyStudioController::class, 'update'])->middleware('throttle:studio')->name('listings.update');
        Route::post('listings/{listing}/status', [AgencyStudioController::class, 'changeStatus'])->middleware('throttle:studio')->name('listings.status');
        Route::get('listings/{listing}/marketing', [AgencyStudioController::class, 'marketing'])->name('listings.marketing');
        Route::post('listings/{listing}/marketing', [AgencyStudioController::class, 'marketingGenerate'])->middleware('throttle:checkout')->name('listings.marketing.generate');

        Route::middleware('agency.role:principal,admin')->group(function () {
            Route::put('setup/details', [SetupController::class, 'updateDetails'])->name('setup.details');
            Route::get('storefront', [StorefrontEditorController::class, 'agencyShow'])->name('storefront.edit');
            Route::post('storefront', [StorefrontEditorController::class, 'agencyUpdate'])->name('storefront.update');
            Route::put('storefront/team', [StorefrontEditorController::class, 'agencyTeam'])->name('storefront.team');
            Route::get('portals', [PortalsController::class, 'agencyIndex'])->name('portals.index');
            Route::put('portals/{portal}', [PortalsController::class, 'agencyUpdate'])->name('portals.update');
            Route::post('portals/{portal}/feed', [PortalsController::class, 'agencyFeed'])->name('portals.feed');
            Route::post('portals/{portal}/resend', [PortalsController::class, 'agencyResend'])->middleware('throttle:10,1')->name('portals.resend');
            Route::post('portal-requests', [PortalsController::class, 'agencyRequest'])->middleware('throttle:5,1')->name('portals.request');
            Route::get('socialrealestate/connect', [SreConnectController::class, 'start'])->defaults('area', 'agency')->name('sre.connect');
            Route::get('socialrealestate/callback', [SreConnectController::class, 'callback'])->defaults('area', 'agency')->name('sre.callback');
            Route::get('socialrealestate/join', [SreConnectController::class, 'join'])->defaults('area', 'agency')->name('sre.join');
            Route::delete('socialrealestate', [SreConnectController::class, 'disconnect'])->defaults('area', 'agency')->name('sre.disconnect');
            Route::put('inbox-target', [InboxController::class, 'target'])->name('inbox.target');
            Route::get('contacts', [ContactsController::class, 'index'])->name('contacts.index');
            Route::get('contacts/export', [ContactsController::class, 'export'])->middleware('throttle:5,1')->name('contacts.export');
            Route::get('contacts/{contact}', [ContactsController::class, 'show'])->whereNumber('contact')->name('contacts.show');
            Route::patch('contacts/{contact}', [ContactsController::class, 'update'])->name('contacts.update');
            Route::post('contacts/{contact}/consent', [ContactsController::class, 'consent'])->name('contacts.consent');
            Route::post('contacts/{contact}/merge', [ContactsController::class, 'merge'])->name('contacts.merge');
            Route::post('contact-imports', [ContactsController::class, 'importStore'])->middleware('throttle:10,1')->name('contact-imports.store');
            Route::put('contact-imports/{import}/columns', [ContactsController::class, 'importColumns'])->name('contact-imports.columns');
            Route::post('contact-imports/{import}/run', [ContactsController::class, 'importRun'])->middleware('throttle:5,1')->name('contact-imports.run');
            Route::delete('contact-imports/{import}', [ContactsController::class, 'importCancel'])->name('contact-imports.cancel');
            Route::post('contact-imports/{import}/undo', [ContactsController::class, 'importUndo'])->middleware('throttle:5,1')->name('contact-imports.undo');
            Route::get('import', [ListingImportController::class, 'index'])->name('import.index');
            Route::post('import', [ListingImportController::class, 'store'])->middleware('throttle:10,1')->name('import.store');
            Route::post('import/{import}/run', [ListingImportController::class, 'run'])->middleware('throttle:5,1')->name('import.run');
            Route::delete('import/{import}', [ListingImportController::class, 'cancel'])->name('import.cancel');
            Route::post('import/{import}/undo', [ListingImportController::class, 'undo'])->middleware('throttle:5,1')->name('import.undo');
            Route::get('api', [ApiPartnersController::class, 'index'])->name('api.index');
            Route::post('api', [ApiPartnersController::class, 'store'])->middleware('throttle:10,1')->name('api.store');
            Route::post('api/{client}/secret', [ApiPartnersController::class, 'rotate'])->middleware('throttle:10,1')->name('api.rotate');
            Route::post('api/{client}/toggle', [ApiPartnersController::class, 'toggle'])->name('api.toggle');
            Route::delete('api/{client}', [ApiPartnersController::class, 'destroy'])->name('api.destroy');
            Route::post('api/{client}/webhooks', [ApiPartnersController::class, 'storeWebhook'])->middleware('throttle:10,1')->name('api.webhooks.store');
            Route::post('webhooks/{endpoint}/toggle', [ApiPartnersController::class, 'toggleWebhook'])->name('api.webhooks.toggle');
            Route::post('webhooks/{endpoint}/test', [ApiPartnersController::class, 'pingWebhook'])->middleware('throttle:10,1')->name('api.webhooks.test');
            Route::delete('webhooks/{endpoint}', [ApiPartnersController::class, 'destroyWebhook'])->name('api.webhooks.destroy');
            Route::post('webhook-deliveries/{delivery}/replay', [ApiPartnersController::class, 'replay'])->middleware('throttle:30,1')->name('api.webhooks.replay');
            Route::post('setup/brand', [SetupController::class, 'updateBrand'])->name('setup.brand');
            Route::post('team/invitations', [TeamController::class, 'invite'])->middleware('throttle:public-forms')->name('team.invite');
            Route::delete('team/invitations/{invitation}', [TeamController::class, 'revoke'])->name('team.revoke');

            Route::get('packages', [PackageController::class, 'index'])->name('packages.index');
            Route::post('packages', [PackageController::class, 'store'])->name('packages.store');
            Route::post('packages/templates', [PackageController::class, 'copyTemplates'])->name('packages.templates');
            Route::put('packages/refund-policy', [PackageController::class, 'refundPolicy'])->name('packages.refund-policy');
            Route::put('packages/{package}', [PackageController::class, 'update'])->name('packages.update');
            Route::delete('packages/{package}', [PackageController::class, 'destroy'])->name('packages.destroy');

            Route::get('approvals', [AgencyApprovalController::class, 'index'])->name('approvals.index');
            Route::post('approvals/{review}/approve', [AgencyApprovalController::class, 'approve'])->name('approvals.approve');
            Route::post('approvals/{review}/send-back', [AgencyApprovalController::class, 'sendBack'])->name('approvals.send-back');

            Route::get('promo-codes', [AgencyPromoCodeController::class, 'index'])->name('promo-codes.index');
            Route::post('promo-codes', [AgencyPromoCodeController::class, 'store'])->name('promo-codes.store');
            Route::patch('promo-codes/{code}', [AgencyPromoCodeController::class, 'update'])->name('promo-codes.update');
        });

        Route::middleware('agency.role:principal')->prefix('payments')->name('payments.')->group(function () {
            Route::get('/', [PaymentsController::class, 'show'])->name('show');
            Route::post('connect', [PaymentsController::class, 'connect'])->name('connect');
            Route::get('return', [PaymentsController::class, 'returned'])->name('return');
            Route::get('refresh', [PaymentsController::class, 'refresh'])->name('refresh');
        });

        Route::middleware('agency.role:principal')->prefix('billing')->name('billing.')->group(function () {
            Route::get('/', [BillingController::class, 'show'])->name('show');
            Route::post('checkout', [BillingController::class, 'checkout'])->name('checkout');
            Route::post('portal', [BillingController::class, 'portal'])->name('portal');
            Route::put('plan', [BillingController::class, 'changePlan'])->name('plan');
            Route::post('cancel', [BillingController::class, 'cancel'])->name('cancel');
            Route::post('resume', [BillingController::class, 'resume'])->name('resume');
        });
    });
});

Route::middleware(['site:platform', 'auth', 'verified', 'platform'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', AdminDashboardController::class)->name('dashboard');
    Route::get('design-system', fn () => Inertia::render('admin/design-system'))->name('design-system');
    Route::get('storefront', [StorefrontEditorController::class, 'adminShow'])->name('storefront.edit');
    Route::post('storefront', [StorefrontEditorController::class, 'adminUpdate'])->name('storefront.update');
    Route::get('portals', [PortalDirectoryController::class, 'index'])->name('portals.index');
    Route::post('portals', [PortalDirectoryController::class, 'store'])->name('portals.store');
    Route::put('portals/{portal}', [PortalDirectoryController::class, 'update'])->name('portals.update');
    Route::get('storefront/portals', [PortalsController::class, 'adminIndex'])->name('storefront.portals');
    Route::put('storefront/portals/{portal}', [PortalsController::class, 'adminUpdate'])->name('storefront.portals.update');
    Route::post('storefront/portals/{portal}/feed', [PortalsController::class, 'adminFeed'])->name('storefront.portals.feed');
    Route::get('funnel', FunnelController::class)->name('funnel');
    Route::get('pricing', [PricingController::class, 'index'])->name('pricing.index');
    Route::put('pricing/plans/{plan}', [PricingController::class, 'updatePlan'])->name('pricing.plans.update');
    Route::put('pricing/packages/{package}', [PricingController::class, 'updatePackage'])->name('pricing.packages.update');
    Route::put('pricing/savings', [PricingController::class, 'updateSavings'])->name('pricing.savings.update');
    Route::put('pricing/socialrealestate', [PricingController::class, 'updateSre'])->name('pricing.sre.update');
    Route::put('pricing/messaging', [PricingController::class, 'updateMessaging'])->name('pricing.messaging.update');
    Route::get('enquiries', [AdminEnquiryController::class, 'index'])->name('enquiries.index');
    Route::get('privacy', [AdminPrivacyRequestController::class, 'index'])->name('privacy.index');
    Route::post('privacy/export', [AdminPrivacyRequestController::class, 'export'])->middleware('throttle:10,1')->name('privacy.export');
    Route::delete('privacy', [AdminPrivacyRequestController::class, 'destroy'])->middleware('throttle:10,1')->name('privacy.destroy');
    Route::get('agencies', [AdminAgencyController::class, 'index'])->name('agencies.index');
    Route::post('agencies/{agency}/licence', [AdminAgencyController::class, 'verifyLicence'])->name('agencies.licence.verify');
    Route::delete('agencies/{agency}/licence', [AdminAgencyController::class, 'unverifyLicence'])->name('agencies.licence.unverify');
    Route::get('listings/{listing}/edit', [AdminStudioController::class, 'edit'])->name('listings.edit');
    Route::post('listings/{listing}/media', [AdminStudioController::class, 'mediaStore'])->middleware('throttle:studio')->name('listings.media.store');
    Route::post('listings/{listing}/media/links', [AdminStudioController::class, 'mediaLink'])->middleware('throttle:studio')->name('listings.media.link');
    Route::put('listings/{listing}/media/order', [AdminStudioController::class, 'mediaOrder'])->middleware('throttle:studio')->name('listings.media.order');
    Route::get('listings/{listing}/media', [AdminStudioController::class, 'mediaIndex'])->name('listings.media.index');
    Route::post('listings/{listing}/media/recommended-order', [AdminStudioController::class, 'mediaRecommendedOrder'])->middleware('throttle:studio')->name('listings.media.recommended');
    Route::patch('listings/{listing}/media/{media}', [AdminStudioController::class, 'mediaUpdate'])->middleware('throttle:studio')->name('listings.media.update');
    Route::delete('listings/{listing}/media/{media}', [AdminStudioController::class, 'mediaDestroy'])->middleware('throttle:studio')->name('listings.media.destroy');
    Route::post('listings/{listing}/ai/photos', [AdminStudioController::class, 'aiPhotos'])->middleware('throttle:checkout')->name('listings.ai.photos');
    Route::post('listings/{listing}/ai/suggestions/{suggestion}', [AdminStudioController::class, 'aiAnswer'])->middleware('throttle:studio')->name('listings.ai.answer');
    Route::post('listings/{listing}/ai/write', [AdminStudioController::class, 'aiWrite'])->middleware('throttle:checkout')->name('listings.ai.write');
    Route::patch('listings/{listing}', [AdminStudioController::class, 'update'])->middleware('throttle:studio')->name('listings.update');
    Route::post('listings/{listing}/status', [AdminStudioController::class, 'changeStatus'])->middleware('throttle:studio')->name('listings.status');
    Route::get('listings/{listing}/marketing', [AdminStudioController::class, 'marketing'])->name('listings.marketing');
    Route::post('listings/{listing}/marketing', [AdminStudioController::class, 'marketingGenerate'])->middleware('throttle:checkout')->name('listings.marketing.generate');
    Route::get('billing', [AdminBillingController::class, 'index'])->name('billing.index');
    Route::post('billing/orders/{order}/refund', [AdminBillingController::class, 'refund'])->name('billing.refund');
    Route::get('approvals', [AdminApprovalController::class, 'index'])->name('approvals.index');
    Route::post('approvals/{review}/approve', [AdminApprovalController::class, 'approve'])->name('approvals.approve');
    Route::post('approvals/{review}/send-back', [AdminApprovalController::class, 'sendBack'])->name('approvals.send-back');
    Route::get('promo-codes', [AdminPromoCodeController::class, 'index'])->name('promo-codes.index');
    Route::post('promo-codes', [AdminPromoCodeController::class, 'store'])->name('promo-codes.store');
    Route::patch('promo-codes/{code}', [AdminPromoCodeController::class, 'update'])->name('promo-codes.update');
    Route::patch('enquiries/{enquiry}', [AdminEnquiryController::class, 'update'])->name('enquiries.update');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
