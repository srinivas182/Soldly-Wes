<?php

use App\Http\Controllers\Academy\AcademyController;
use App\Http\Controllers\Academy\AcademyMediaController;
use App\Http\Controllers\Admin\AcademyController as AdminAcademyController;
use App\Http\Controllers\Admin\AdsController as AdminAdsController;
use App\Http\Controllers\Admin\AgencyController as AdminAgencyController;
use App\Http\Controllers\Admin\AgentToolsController as AdminAgentToolsController;
use App\Http\Controllers\Admin\AiAssistantsController as AdminAiAssistantsController;
use App\Http\Controllers\Admin\ApprovalController as AdminApprovalController;
use App\Http\Controllers\Admin\AssistedMovesController;
use App\Http\Controllers\Admin\BillingController as AdminBillingController;
use App\Http\Controllers\Admin\CellsController;
use App\Http\Controllers\Admin\ConveyancerDirectoryController as AdminConveyancerDirectoryController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DevelopersController as AdminDevelopersController;
use App\Http\Controllers\Admin\EnquiryController as AdminEnquiryController;
use App\Http\Controllers\Admin\FunnelController;
use App\Http\Controllers\Admin\HqAskController;
use App\Http\Controllers\Admin\HqSearchController;
use App\Http\Controllers\Admin\IdeasController as AdminIdeasController;
use App\Http\Controllers\Admin\IntegrationsController as AdminIntegrationsController;
use App\Http\Controllers\Admin\LetterboxPartnersController;
use App\Http\Controllers\Admin\ListingsController as AdminListingsController;
use App\Http\Controllers\Admin\MarketplaceController as AdminMarketplaceController;
use App\Http\Controllers\Admin\McsController as AdminMcsController;
use App\Http\Controllers\Admin\McsResultsController;
use App\Http\Controllers\Admin\MovesController as AdminMovesController;
use App\Http\Controllers\Admin\PartnersController as AdminPartnersController;
use App\Http\Controllers\Admin\PartnerStatementsController;
use App\Http\Controllers\Admin\PhoneAppsController;
use App\Http\Controllers\Admin\PortalDirectoryController;
use App\Http\Controllers\Admin\PortalLinksController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\PrivacyRequestController as AdminPrivacyRequestController;
use App\Http\Controllers\Admin\PrivateSellingController;
use App\Http\Controllers\Admin\PromoCodeController as AdminPromoCodeController;
use App\Http\Controllers\Admin\ReelMusicController;
use App\Http\Controllers\Admin\RevenueController;
use App\Http\Controllers\Admin\RewardsController as AdminRewardsController;
use App\Http\Controllers\Admin\SecurityLogController;
use App\Http\Controllers\Admin\SrePaymentsController;
use App\Http\Controllers\Admin\SreStatementController;
use App\Http\Controllers\Admin\StudioController as AdminStudioController;
use App\Http\Controllers\Admin\SuburbsController as AdminSuburbsController;
use App\Http\Controllers\Admin\TemplateReviewController;
use App\Http\Controllers\Admin\TrustController as AdminTrustController;
use App\Http\Controllers\Admin\WebsiteRequestsController as AdminWebsiteRequestsController;
use App\Http\Controllers\Admin\WorkQueueController;
use App\Http\Controllers\AdPublicController;
use App\Http\Controllers\AdsController;
use App\Http\Controllers\Agency\AgentNumbersController;
use App\Http\Controllers\Agency\AgentToolsController;
use App\Http\Controllers\Agency\AgentWebsitesController as AgencyAgentWebsitesController;
use App\Http\Controllers\Agency\AiCreditsController;
use App\Http\Controllers\Agency\ApiPartnersController;
use App\Http\Controllers\Agency\ApprovalController as AgencyApprovalController;
use App\Http\Controllers\Agency\BillingController;
use App\Http\Controllers\Agency\ContactsController;
use App\Http\Controllers\Agency\FullServiceRequestsController as AgencyFullServiceController;
use App\Http\Controllers\Agency\HelpController as AgencyHelpController;
use App\Http\Controllers\Agency\HelpJobsController as AgencyHelpJobsController;
use App\Http\Controllers\Agency\HelpReportsController as AgencyHelpReportsController;
use App\Http\Controllers\Agency\ListingImportController;
use App\Http\Controllers\Agency\MoveController as AgencyMoveController;
use App\Http\Controllers\Agency\MoveImportController as AgencyMoveImportController;
use App\Http\Controllers\Agency\NetworkAdminController;
use App\Http\Controllers\Agency\NetworkController as AgencyNetworkController;
use App\Http\Controllers\Agency\NetworkEarningsController;
use App\Http\Controllers\Agency\OfficeController;
use App\Http\Controllers\Agency\PackageController;
use App\Http\Controllers\Agency\PaymentsController;
use App\Http\Controllers\Agency\PromoCodeController as AgencyPromoCodeController;
use App\Http\Controllers\Agency\SetupController;
use App\Http\Controllers\Agency\StudioController as AgencyStudioController;
use App\Http\Controllers\Agency\SwitchAgencyController;
use App\Http\Controllers\Agency\TeamController;
use App\Http\Controllers\Agency\WebsiteBotController;
use App\Http\Controllers\Agency\WebsiteRequestsController;
use App\Http\Controllers\Agent\AgentPlanController;
use App\Http\Controllers\Agent\AgentWebsiteController;
use App\Http\Controllers\Agent\AppraisalRequestsController as AgentAppraisalRequestsController;
use App\Http\Controllers\Agent\BookingsController as AgentBookingsController;
use App\Http\Controllers\Agent\CalendarController;
use App\Http\Controllers\Agent\ContactExportController;
use App\Http\Controllers\Agent\ContactsController as AgentContactsController;
use App\Http\Controllers\Agent\EarningsController;
use App\Http\Controllers\Agent\MailboxController;
use App\Http\Controllers\Agent\NetworkMembershipController;
use App\Http\Controllers\Agent\ReferralsController as AgentReferralsController;
use App\Http\Controllers\Agent\ScorecardController as AgentScorecardController;
use App\Http\Controllers\Agent\ServicesController;
use App\Http\Controllers\Agent\StudioController as AgentStudioController;
use App\Http\Controllers\Agent\TasksController;
use App\Http\Controllers\AlertClickController;
use App\Http\Controllers\AppLinksController;
use App\Http\Controllers\Areas\AgencyDemandController;
use App\Http\Controllers\Areas\AgencyHomeController;
use App\Http\Controllers\Areas\AgentHomeController;
use App\Http\Controllers\Areas\BuyerHomeController;
use App\Http\Controllers\Areas\HomeController;
use App\Http\Controllers\Areas\SellerDocumentsController;
use App\Http\Controllers\Areas\SellerHomeController;
use App\Http\Controllers\BookingManageController;
use App\Http\Controllers\Bot\AskSoldlyController;
use App\Http\Controllers\Bot\TenantBotController;
use App\Http\Controllers\Brand\AgentBrandController;
use App\Http\Controllers\Brand\BrandFontController;
use App\Http\Controllers\Brand\BrandKitController;
use App\Http\Controllers\Brand\LibraryController;
use App\Http\Controllers\Brand\TemplatesController;
use App\Http\Controllers\BriefAnswersController;
use App\Http\Controllers\Buyer\AlertsController;
use App\Http\Controllers\Buyer\BriefsController as BuyerBriefsController;
use App\Http\Controllers\Buyer\BuyerAccountController;
use App\Http\Controllers\Buyer\HomeForYouController;
use App\Http\Controllers\Buyer\SavedHomesController;
use App\Http\Controllers\Buyer\SearchController as BuyerSearchController;
use App\Http\Controllers\Campaigns\CampaignController;
use App\Http\Controllers\Campaigns\CampaignPublicController;
use App\Http\Controllers\Campaigns\CampaignSettingsController;
use App\Http\Controllers\Coach\CoachController;
use App\Http\Controllers\Contracts\PartnerContractController;
use App\Http\Controllers\Contracts\SellerContractController;
use App\Http\Controllers\ConveyancerWorkspaceController;
use App\Http\Controllers\Copilot\CopilotController;
use App\Http\Controllers\Crm\CrmController;
use App\Http\Controllers\Crm\CrmWebhookController;
use App\Http\Controllers\Demo\DemoController;
use App\Http\Controllers\Designer\DesignerController;
use App\Http\Controllers\Developer\AuthorizeController;
use App\Http\Controllers\Developer\DeveloperPortalController;
use App\Http\Controllers\DisclosurePublicController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\Feeds\ReaxmlFeedController;
use App\Http\Controllers\Feeds\ScheduledFeedsController;
use App\Http\Controllers\GoalsController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Help\FullServiceController;
use App\Http\Controllers\Help\SellerHelpController;
use App\Http\Controllers\IdeasController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\InspectionPublicController;
use App\Http\Controllers\InspectionsController;
use App\Http\Controllers\Internal\CellsHqController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\Leads\AuthoritiesController;
use App\Http\Controllers\Leads\BuyerLeadsController;
use App\Http\Controllers\Leads\DealsController;
use App\Http\Controllers\Leads\ListingsController;
use App\Http\Controllers\Leads\NewLeadsController;
use App\Http\Controllers\Leads\ProposalsController;
use App\Http\Controllers\Leads\QuickAddController;
use App\Http\Controllers\Leads\RoutingController;
use App\Http\Controllers\Leads\VendorReportsController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\Listing\NewSaleListingController;
use App\Http\Controllers\ListingBuyersController;
use App\Http\Controllers\ListingPreviewController;
use App\Http\Controllers\Mcp\McpController;
use App\Http\Controllers\McsController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\Network\FinishJoiningController;
use App\Http\Controllers\Network\JoinController as NetworkJoinController;
use App\Http\Controllers\Network\ReferController;
use App\Http\Controllers\NewsletterPublicController;
use App\Http\Controllers\NewslettersController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\OfferPublicController;
use App\Http\Controllers\OfferRoomController;
use App\Http\Controllers\OffersController;
use App\Http\Controllers\Partners\PartnerDashboardController;
use App\Http\Controllers\Partners\PublicPartnersController;
use App\Http\Controllers\Partners\ReferralLinkController;
use App\Http\Controllers\PayLaterController;
use App\Http\Controllers\PlansController;
use App\Http\Controllers\PlanUnsubscribeController;
use App\Http\Controllers\Platform\AgentServicesController;
use App\Http\Controllers\Platform\AppraisalRequestController as MainAppraisalController;
use App\Http\Controllers\Platform\EnquiryController as PlatformEnquiryController;
use App\Http\Controllers\Platform\FindAgentController;
use App\Http\Controllers\Platform\JoinController;
use App\Http\Controllers\Platform\MainSearchController;
use App\Http\Controllers\Platform\PackageCreditController;
use App\Http\Controllers\Platform\PageController;
use App\Http\Controllers\Platform\SellPagesController;
use App\Http\Controllers\PortalHealthController;
use App\Http\Controllers\PortalsController;
use App\Http\Controllers\Projects\AgentProjectsController;
use App\Http\Controllers\Projects\NetworkProjectsController;
use App\Http\Controllers\Projects\ProjectPageController;
use App\Http\Controllers\Projects\ProjectPartnerController;
use App\Http\Controllers\PropertyCard\HelperController;
use App\Http\Controllers\PropertyCard\PropertyCardController;
use App\Http\Controllers\ProposalPublicController;
use App\Http\Controllers\Rental\ApplicationsController as RentalApplicationsController;
use App\Http\Controllers\Rental\NewRentalController;
use App\Http\Controllers\Rental\RenterController;
use App\Http\Controllers\Results\ManageReviewsController;
use App\Http\Controllers\Results\ResultsController;
use App\Http\Controllers\Results\WriteReviewController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Seller\CheckoutController as SellerCheckoutController;
use App\Http\Controllers\Seller\StudioController as SellerStudioController;
use App\Http\Controllers\Seller\StudioEntryController as SellerStudioEntryController;
use App\Http\Controllers\Seller\SubmitListingController;
use App\Http\Controllers\Seller\YourAgentController;
use App\Http\Controllers\SigningController;
use App\Http\Controllers\Site\AgencyWebsiteBuilderController;
use App\Http\Controllers\Site\AgentWebsiteBuilderController;
use App\Http\Controllers\Site\SitePageController;
use App\Http\Controllers\Site\WebsiteBuilderController;
use App\Http\Controllers\SiteFilesController;
use App\Http\Controllers\SiteHomeController;
use App\Http\Controllers\SreAgentAccountController;
use App\Http\Controllers\SreConnectController;
use App\Http\Controllers\SreConnectionController;
use App\Http\Controllers\SrePayController;
use App\Http\Controllers\Storefront\AddressController;
use App\Http\Controllers\Storefront\AgentBookingController;
use App\Http\Controllers\Storefront\AgentSiteController;
use App\Http\Controllers\Storefront\AppraisalQrScanController;
use App\Http\Controllers\Storefront\AppraisalRequestController;
use App\Http\Controllers\Storefront\AssistantChatController;
use App\Http\Controllers\Storefront\BuyerAlertController;
use App\Http\Controllers\Storefront\DomainController;
use App\Http\Controllers\Storefront\EstimateController;
use App\Http\Controllers\Storefront\GuideController;
use App\Http\Controllers\Storefront\ListingPhotoController;
use App\Http\Controllers\Storefront\ListingReelController;
use App\Http\Controllers\Storefront\LocalAgencyController;
use App\Http\Controllers\Storefront\OfferFormController;
use App\Http\Controllers\Storefront\PropertyController;
use App\Http\Controllers\Storefront\StorefrontPageController;
use App\Http\Controllers\Storefront\SuburbPageController;
use App\Http\Controllers\Storefront\TlsAllowController;
use App\Http\Controllers\Storefront\TrackController;
use App\Http\Controllers\StorefrontEditorController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\ToursController;
use App\Http\Controllers\Trust\ReportController;
use App\Http\Controllers\UnsubscribeController;
use App\Http\Controllers\VendorOffersController;
use App\Http\Controllers\VendorPageController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\Voice\PhoneLineController;
use App\Http\Controllers\Webhooks\DomainEnquiryController;
use App\Http\Controllers\Webhooks\InboundEmailController;
use App\Http\Controllers\Webhooks\SesEventsController;
use App\Http\Controllers\Webhooks\TwilioController;
use App\Http\Controllers\Webhooks\VoiceController;
use App\Http\Controllers\Widget\WebsiteController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// "/" is the agency landing page on the platform domain and the storefront home page on a
// storefront's domain (see IdentifyStorefront). Legal pages are served on both.
Route::get('/', SiteHomeController::class)->name('home');
Route::controller(PageController::class)->group(function () {
    Route::get('privacy', 'privacy')->name('legal.privacy');
    Route::get('terms', 'terms')->name('legal.terms');
    Route::get('collection-notice', 'collectionNotice')->name('legal.collection');
    Route::get('partner-terms', 'partnerTerms')->name('legal.partner-terms');
});

// Storefronts only: free price estimate and "track my property".
Route::middleware('site:storefront')->group(function () {
    AdPublicController::storefrontRoutes(); // an ad's landing link (Sprint 33.8)
    Route::get('address-suggestions', AddressController::class)->middleware('throttle:address-lookup')->name('address.suggest');
    Route::get('q/{code}', AppraisalQrScanController::class)->where('code', '[a-zA-Z0-9]{8}')->middleware('throttle:60,1')->name('appraisal-qr.scan'); // Sprint 45.1
    Route::get('estimate', [EstimateController::class, 'create'])->name('estimate.create');
    Route::post('estimate', [EstimateController::class, 'store'])->middleware('throttle:estimates')->name('estimate.store');
    Route::get('estimate/{estimate}', [EstimateController::class, 'show'])->name('estimate.show');
    Route::post('estimate/{estimate}/track', [TrackController::class, 'store'])->middleware('throttle:public-forms')->name('track.store');
    Route::post('estimate/{estimate}/appraisal', AppraisalRequestController::class)->middleware('throttle:public-forms')->name('estimate.appraisal');
    Route::get('estimate/{estimate}/start', [EstimateController::class, 'start'])->middleware(['auth', 'throttle:public-forms'])->name('estimate.start'); // Sprint 26.1
    Route::get('track/{token}/confirm', [TrackController::class, 'confirm'])->name('track.confirm');
    Route::get('track/{token}/stop', [TrackController::class, 'stop'])->name('track.stop');

    Route::get('buyer-alerts', [BuyerAlertController::class, 'create'])->name('buyer-alerts.create');
    Route::post('buyer-alerts', [BuyerAlertController::class, 'store'])->middleware('throttle:public-forms')->name('buyer-alerts.store');
    Route::get('buyer-alerts/{token}/confirm', [BuyerAlertController::class, 'confirm'])->name('buyer-alerts.confirm');
    Route::get('buyer-alerts/{token}/stop', [BuyerAlertController::class, 'stop'])->name('buyer-alerts.stop');
    Route::get('buyer-alerts/{token}', [BuyerAlertController::class, 'manage'])->where('token', '[A-Za-z0-9]{48}')->name('buyer-alerts.manage');
    Route::post('buyer-alerts/{token}/frequency', [BuyerAlertController::class, 'frequency'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:public-forms')->name('buyer-alerts.frequency');
    Route::post('buyer-alerts/{token}/unsubscribe', [BuyerAlertController::class, 'unsubscribe'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:public-forms')->name('buyer-alerts.unsubscribe');
    Route::post('buyer-alerts/{token}/stop-all', [BuyerAlertController::class, 'stopAll'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:public-forms')->name('buyer-alerts.stop-all');
    Route::get('buyer-alerts/{token}/keep', [BuyerAlertController::class, 'keep'])->where('token', '[A-Za-z0-9]{48}')->name('buyer-alerts.keep');
    Route::get('suburb-suggestions', [BuyerAlertController::class, 'suburbs'])->middleware('throttle:address-lookup')->name('suburbs.suggest');

    Route::get('results', ResultsController::class)->name('storefront.results'); // verified results and reviews (Sprint 17.2)
    RenterController::routes(); // online rental applications (Sprint 17.3)
    ReportController::storefrontRoutes(); // the report button (Sprint 17.6)
    NetworkJoinController::routes(); // "Join our network" (Sprint 18.1)
    AgentBookingController::routes(); // book a call, video call or appraisal (Sprint 33.3); before the agent's other pages
    AgentSiteController::routes(); // agents' own pages (Sprint 18.2)
    TenantBotController::routes(); // the agency's website bot (Sprint 39.3)
    ReferController::routes(); // "Refer someone" (Sprint 18.3)
    ProjectPageController::routes(); // project pages (Sprint 18.4)
    Route::get('staying-safe', [StorefrontPageController::class, 'safety'])->name('storefront.safety'); // scam advice (Sprint 17.6)
    Route::get('our-team', [StorefrontPageController::class, 'team'])->name('storefront.team');
    Route::get('local-agents/{slug}', LocalAgencyController::class)->where('slug', '[a-z0-9-]+')->name('local-agents.show');
    Route::get('about-us', [StorefrontPageController::class, 'about'])->name('storefront.about');
    Route::get('contact-us', [StorefrontPageController::class, 'contact'])->name('storefront.contact');
    Route::post('contact-us', [StorefrontPageController::class, 'contactStore'])->middleware('throttle:public-forms')->name('storefront.contact.store');
    Route::get('properties', [PropertyController::class, 'index'])->name('properties.index');
    Route::get('property/{slug}', [PropertyController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('properties.show');
    Route::get('property/{slug}/photos', [PropertyController::class, 'photos'])->where('slug', '[a-z0-9-]+')->name('properties.photos');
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
    Route::get('listing-reels/{listing}/{version}.{ext}', [ListingReelController::class, 'show'])->where(['listing' => '[0-9a-z]{26}', 'version' => '[0-9a-f]{16}', 'ext' => 'mp4|jpg'])->name('listing-reels.show'); // Sprint 16.4

    Route::get('guides', [GuideController::class, 'index'])->name('guides.index');
    Route::get('guides/selling-privately-in-{state}', [GuideController::class, 'show'])->where('state', '[a-zA-Z]{2,3}')->name('guides.show');
    Route::get('sell-privately/{state}/{slug}', SuburbPageController::class)->where(['state' => '[a-z]{2,3}', 'slug' => '[a-z0-9-]+'])->name('suburbs.page');
});
// Listing photos on every address (Sprint 51.4): a public listing's photos are public, and back-office pages on the
// main address show them too (website template previews, similar homes in a preview).
Route::get('listing-photos/{listing}/{media}/{file}', ListingPhotoController::class)->where(['listing' => '[0-9a-z]{26}', 'media' => '[0-9]+', 'file' => '(thumb|medium|large)\.jpg|file\.pdf'])->name('listing-photos.show');

// SoldSolo for agencies only.
// The developer portal (Sprint 13.1), on its own host.
Route::middleware('site:developers')->group(fn () => DeveloperPortalController::routes());

// "Connect to SoldSolo": an agency principal approves a developer app (Sprint 13.1).
Route::middleware(['site:platform', 'auth', 'verified'])->group(function () {
    Route::get('oauth/authorize', [AuthorizeController::class, 'show'])->name('oauth.authorize');
    Route::post('oauth/authorize', [AuthorizeController::class, 'decide'])->middleware('throttle:20,1')->name('oauth.decide');
    PackageCreditController::routes(); // packages bought for a property (Sprint 30.3)
});

Route::middleware('site:platform')->group(function () {
    Route::controller(PageController::class)->group(function () {
        Route::get('about', 'about')->name('about');
        Route::get('help', 'help')->name('help');
        Route::get('developers', 'developers')->name('developers');
        Route::get('contact', 'contact')->name('contact');
    });
    Route::get('demo', [PlatformEnquiryController::class, 'demo'])->name('demo');
    AskSoldlyController::routes(); // Ask Soldly on the main site (Sprint 39.2)
    Route::get('partners', [PublicPartnersController::class, 'show'])->name('partners.landing'); // Sprint 40.4
    Route::post('partners/sign-up', [PublicPartnersController::class, 'signUp'])->middleware(['guest', 'throttle:5,1'])->name('partners.sign-up');
    Route::get('r/{code}', ReferralLinkController::class)->where('code', '[A-Za-z0-9]{4,16}')->middleware('throttle:60,1')->name('partner.link'); // Sprint 40.1

    // The software page is "/" again (Sprint 36.1); one page each for agencies and agents, and moving in (Sprint 36.3).
    Route::get('for-agencies', [SellPagesController::class, 'forAgencies'])->name('for-agencies');
    Route::get('for-agents', [SellPagesController::class, 'forAgents'])->name('for-agents');
    Route::get('move', [SellPagesController::class, 'move'])->name('main.move');

    // Every home in one search on the main site (Sprint 29.1).
    Route::get('buy', [MainSearchController::class, 'buy'])->name('main.buy');
    Route::get('rent', [MainSearchController::class, 'rent'])->name('main.rent');
    Route::get('sold', [MainSearchController::class, 'sold'])->name('main.sold');

    // Suggestions as people type (Sprint 29.4). Not /suburb-suggestions or /address-suggestions:
    // storefronts use those addresses, and one address can only have one route.
    Route::get('suggest/suburbs', [BuyerAlertController::class, 'suburbs'])->middleware('throttle:address-lookup')->name('main.suggest.suburbs');
    Route::get('suggest/addresses', AddressController::class)->middleware('throttle:address-lookup')->name('main.suggest.addresses');

    // Ways to sell, websites, pricing and joining (Sprint 29.7).
    Route::get('sell', [SellPagesController::class, 'sell'])->name('main.sell');
    Route::get('sell/privately', [SellPagesController::class, 'privately'])->name('main.sell.privately');
    Route::get('sell/agent-assisted', [SellPagesController::class, 'assisted'])->name('main.sell.assisted');
    Route::get('sell/with-an-agent', [SellPagesController::class, 'withAgent'])->name('main.sell.agent');
    Route::get('rent-out-privately', [SellPagesController::class, 'rentPrivately'])->name('main.rent.privately');
    Route::get('websites', [SellPagesController::class, 'websites'])->name('main.websites');
    Route::get('pricing', [SellPagesController::class, 'pricing'])->name('main.pricing');
    Route::get('pricing/sell-it-yourself', [SellPagesController::class, 'sellItYourself'])->name('main.pricing.sell'); // Sprint 37.2
    Route::get('go-independent', [SellPagesController::class, 'independent'])->name('main.independent'); // savings calculator (Sprint 35.7)
    Route::get('features/solo-agents', [SellPagesController::class, 'whySoloAgents'])->name('main.features.solo'); // Sprint 69.3
    Route::get('features/private-sellers', [SellPagesController::class, 'whyPrivateSellers'])->name('main.features.sellers'); // Sprint 69.3
    Route::get('features', [SellPagesController::class, 'features'])->name('main.features'); // everything in one place (Sprint 36.2)
    Route::get('how-it-works', [SellPagesController::class, 'howItWorks'])->name('main.how'); // Sprint 52.2
    Route::get('designs', [SellPagesController::class, 'designs'])->name('main.designs'); // Sprint 52.2
    Route::get('join', [SellPagesController::class, 'join'])->name('main.join');
    Route::get('homes-for-sale', [SellPagesController::class, 'homesForSale'])->middleware('throttle:90,1')->name('main.homes'); // Sprint 70.8

    // Find an agent and ask for appraisals (Sprint 29.3).
    Route::get('agents', [FindAgentController::class, 'index'])->name('main.agents');
    Route::get('agent/{slug}', [FindAgentController::class, 'show'])->where('slug', '[0-9]+(-[a-z0-9-]*)?')->name('main.agents.show');
    AgentServicesController::routes(); // services and fees behind a verified mobile (Sprint 35.6)
    Route::get('agencies/{slug}', [FindAgentController::class, 'agency'])->where('slug', '(?!join$|abn$|address$)[a-z0-9-]+')->name('main.agencies.show');
    Route::get('appraisal', [MainAppraisalController::class, 'create'])->name('main.appraisal');
    Route::post('appraisal', [MainAppraisalController::class, 'store'])->middleware('throttle:public-forms')->name('main.appraisal.store');
    Route::get('appraisal/sent', [MainAppraisalController::class, 'sent'])->name('main.appraisal.sent');
    // Sprint 71.6: the agents covering a suburb, for the owner to choose from; and choosing more later (signed link).
    Route::get('appraisal/agents', [MainAppraisalController::class, 'agents'])->middleware('throttle:60,1')->name('main.appraisal.agents');
    Route::get('appraisal/more/{match}', [MainAppraisalController::class, 'more'])->whereNumber('match')->middleware('signed')->name('main.appraisal.more');
    Route::post('appraisal/more/{match}', [MainAppraisalController::class, 'addMore'])->whereNumber('match')->middleware(['signed', 'throttle:public-forms'])->name('main.appraisal.more.store');
    Route::post('enquiries', [PlatformEnquiryController::class, 'store'])->middleware('throttle:public-forms')->name('enquiries.store');

    // Agency sign-up: free trial, no card.
    Route::get('agencies/join', [JoinController::class, 'create'])->name('agencies.join');
    Route::post('agencies/join', [JoinController::class, 'store'])->middleware('throttle:public-forms')->name('agencies.join.store');
    Route::get('solo-agents/join', [JoinController::class, 'createSolo'])->name('agents.join'); // Sprint 69.2: solo agents (agents/{slug} is an agent's website)
    Route::post('solo-agents/join', [JoinController::class, 'storeSolo'])->middleware('throttle:public-forms')->name('agents.join.store');
    Route::post('agencies/join/email-code', [JoinController::class, 'sendCode'])->middleware('throttle:6,1')->name('agencies.join.code'); // Sprint 53.2
    Route::get('agencies/join/thank-you', [JoinController::class, 'thanks'])->middleware('auth')->name('agencies.join.thanks'); // Sprint 53.2
    Route::get('agencies/abn', [JoinController::class, 'abn'])->middleware('throttle:address-lookup')->name('agencies.abn');
    Route::get('agencies/join/designs/{template}', [JoinController::class, 'previewTemplate'])->where('template', '[a-z0-9_-]+')->middleware('throttle:60,1')->name('agencies.join.design'); // Sprint 51.11
    Route::get('agencies/address', [JoinController::class, 'address'])->middleware('throttle:address-lookup')->name('agencies.address'); // Sprint 51.6

    // Team invitations.
    Route::get('invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
    FinishJoiningController::routes(); // network agents finish joining (Sprint 18.1)
    ProjectPartnerController::routes(); // developers' logins (Sprint 18.4)
    Route::post('invitations/{token}/accept', [InvitationController::class, 'accept'])->middleware('auth')->name('invitations.accept');
    Route::post('invitations/{token}/register', [InvitationController::class, 'register'])->middleware(['guest', 'throttle:public-forms'])->name('invitations.register');
});

Route::get('health', HealthController::class)->name('health');
Route::get('c/{token}', [CampaignPublicController::class, 'click'])->where('token', '[a-z0-9]{32}')->middleware('throttle:120,1')->name('campaigns.click');
Route::get('o/{token}.gif', [CampaignPublicController::class, 'open'])->where('token', '[a-z0-9]{32}')->middleware('throttle:240,1')->name('campaigns.open');
Route::match(['get', 'post'], 'campaign-unsubscribe/{token}', [CampaignPublicController::class, 'unsubscribe'])->where('token', '[a-z0-9]{32}')->middleware('throttle:60,1')->withoutMiddleware([ValidateCsrfToken::class])->name('campaigns.unsubscribe');
Route::get('campaign-images/{token}.jpg', [CampaignPublicController::class, 'image'])->where('token', '[a-z0-9]{32}')->middleware('throttle:240,1')->name('campaigns.image');
Route::get('letterbox/{token}', [CampaignPublicController::class, 'partner'])->where('token', '[a-z0-9]{32}')->middleware('throttle:60,1')->name('letterbox.job');
Route::post('letterbox/{token}', [CampaignPublicController::class, 'progress'])->where('token', '[a-z0-9]{32}')->middleware('throttle:20,1')->name('letterbox.progress');
Route::get('internal/tls/allow', TlsAllowController::class)->middleware('throttle:600,1')->name('internal.tls.allow');
Route::post('internal/cells/hq', CellsHqController::class)->middleware('throttle:60,1')->name('internal.cells.hq'); // Sprint 49.5
Route::get('brand-fonts/{file}', BrandFontController::class)->where('file', '[a-z\-]+-(Regular|Bold)\.ttf')->name('brand-fonts.show');
DemoController::routes(); // the demo site's own pages (Sprint 14.6); 404 unless demo mode is on
Route::get('robots.txt', [SiteFilesController::class, 'robots'])->name('robots');
AppLinksController::routes(); // Sprint 15B.3: links open in the phone app
Route::get('manifest.webmanifest', [SiteFilesController::class, 'manifest'])->name('manifest'); // named from .env (Sprint 37.1)
Route::get('developers/openapi-{version}.yaml', [SiteFilesController::class, 'openApi'])->where('version', 'v1|v2')->name('developers.openapi'); // Sprint 38.3
Route::get('sitemap.xml', [SiteFilesController::class, 'sitemap'])->name('sitemap');
Route::get('llms.txt', [SiteFilesController::class, 'llms'])->name('llms');
Route::get('feeds/{token}.{ext}', [ScheduledFeedsController::class, 'pull'])->where(['token' => '[A-Za-z0-9]{48}', 'ext' => 'xml|json'])->middleware(['site:platform', 'throttle:60,1'])->name('feeds.scheduled');
Route::get('feeds/reaxml/{token}.xml', ReaxmlFeedController::class)->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1')->name('feeds.reaxml');
Route::post('webhooks/stripe', StripeWebhookController::class)->middleware('site:platform')->name('webhooks.stripe');
Route::post('crm/webhooks/{crm}/{uuid?}', CrmWebhookController::class)->where(['crm' => 'vaultre|rex|agentbox|eagle', 'uuid' => '[0-9a-f-]{36}'])->middleware(['site:platform', 'throttle:600,1'])->name('crm.webhooks');
BookingManageController::routes(); // a visitor's own booking: calendar, move, cancel (Sprint 33.3)
PlanUnsubscribeController::routes(); // one-click unsubscribe from follow-up plan emails (Sprint 33.4)
NewsletterPublicController::routes(); // newsletter opens, links and unsubscribe (Sprint 33.5)
AdPublicController::routes(); // ad pictures (Sprint 33.8)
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
DisclosurePublicController::routes();
ConveyancerWorkspaceController::routes();
PartnerContractController::routes(); // the contract bundle partner's job page (Sprint 17.1)
Route::get('reviews/{token}', [WriteReviewController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('reviews.write'); // Sprint 17.2
Route::post('reviews/{token}', [WriteReviewController::class, 'store'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:public-forms')->name('reviews.store');
SigningController::routes();
HomeForYouController::routes();
Route::get('alerts/go/{token}', AlertClickController::class)->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:60,1')->name('alerts.go');
Route::get('preview/{token}', [ListingPreviewController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('listing.preview.shared'); // Sprint 44.3
Route::post('preview/{token}/approve', [ListingPreviewController::class, 'approve'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('listing.preview.approve');
Route::get('vendor/{token}', [VendorPageController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('vendor.page');
Route::get('vendor/{token}/documents/{document}', [VendorPageController::class, 'document'])->where('token', '[A-Za-z0-9]{40}')->whereNumber('document')->middleware('throttle:30,1')->name('vendor.page.document');
Route::get('sre-payments/{token}', [SrePayController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1')->name('sre-payments.show'); // Sprint 48.2
Route::post('sre-payments/{token}/pay', [SrePayController::class, 'pay'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('sre-payments.pay');
Route::get('vendor/{token}/report.pdf', [VendorPageController::class, 'report'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1')->name('vendor.page.report'); // Sprint 47.4
Route::post('vendor/{token}/inspections', [VendorPageController::class, 'addTimes'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1')->name('vendor.page.inspections'); // Sprint 47.1
Route::post('vendor/{token}/inspections/{inspection}/cancel', [VendorPageController::class, 'cancelTime'])->where('token', '[A-Za-z0-9]{40}')->whereNumber('inspection')->middleware('throttle:20,1')->name('vendor.page.inspections.cancel');
Route::get('proposals/{token}', [ProposalPublicController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('proposals.public.show');
Route::post('proposals/{token}/views', [ProposalPublicController::class, 'view'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:120,1')->name('proposals.public.view');
Route::post('proposals/{token}/accept', [ProposalPublicController::class, 'accept'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('proposals.public.accept');
Route::post('proposals/{token}/question', [ProposalPublicController::class, 'question'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('proposals.public.question');
Route::get('proposals/{token}/pdf', [ProposalPublicController::class, 'pdf'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1')->name('proposals.public.pdf');
Route::get('offers/{token}', [OfferPublicController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('offers.public.show');
Route::get('vendor-offers/{token}', [VendorOffersController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('offers.vendor.show');
Route::post('vendor-offers/{token}/offers/{offer}', [VendorOffersController::class, 'respond'])->where('token', '[A-Za-z0-9]{40}')->whereNumber('offer')->middleware('throttle:30,1')->name('offers.vendor.respond');
Route::post('vendor-offers/{token}/message', [VendorOffersController::class, 'message'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('offers.vendor.message');
Route::controller(OfferPublicController::class)->middleware('throttle:public-forms')->group(function () {
    Route::post('offers/{token}/accept', 'acceptCounter')->where('token', '[A-Za-z0-9]{40}')->name('offers.public.accept');
    Route::post('offers/{token}/decline', 'declineCounter')->where('token', '[A-Za-z0-9]{40}')->name('offers.public.decline');
    Route::post('offers/{token}/final', 'confirmFinal')->where('token', '[A-Za-z0-9]{40}')->name('offers.public.final');
    Route::post('offers/{token}/verify/bank', 'verifyBank')->where('token', '[A-Za-z0-9]{40}')->name('offers.public.verify-bank');
    Route::post('offers/{token}/verify/document', 'verifyDocument')->where('token', '[A-Za-z0-9]{40}')->name('offers.public.verify-document');
    Route::post('offers/{token}/finance', 'finance')->where('token', '[A-Za-z0-9]{40}')->name('offers.public.finance');
    Route::delete('offers/{token}/finance/{proof}', 'deleteFinance')->where('token', '[A-Za-z0-9]{40}')->whereNumber('proof')->name('offers.public.finance.delete');
    Route::post('offers/{token}', 'update')->where('token', '[A-Za-z0-9]{40}')->name('offers.public.update');
    Route::post('offers/{token}/withdraw', 'withdraw')->where('token', '[A-Za-z0-9]{40}')->name('offers.public.withdraw');
    Route::post('offers/{token}/confirm', 'confirm')->where('token', '[A-Za-z0-9]{40}')->name('offers.public.confirm');
});
Route::get('verification/connectid/callback', [VerificationController::class, 'connectIdCallback'])->middleware('throttle:30,1')->name('verification.connectid.callback');
Route::post('webhooks/verification/document', [VerificationController::class, 'documentWebhook'])->middleware(['site:platform', 'throttle:120,1'])->name('webhooks.verification.document');
VoiceController::routes(); // the AI phone line (Sprint 16.2)
Route::post('webhooks/twilio/messages', [TwilioController::class, 'message'])->middleware(['site:platform', 'throttle:600,1'])->name('webhooks.twilio.messages');
Route::post('webhooks/plivo/messages', [TwilioController::class, 'plivo'])->middleware(['site:platform', 'throttle:600,1'])->name('webhooks.plivo.messages'); // Sprint 73.1
Route::post('webhooks/twilio/status', [TwilioController::class, 'status'])->middleware(['site:platform', 'throttle:1200,1'])->name('webhooks.twilio.status');
Route::post('webhooks/inbound/email', InboundEmailController::class)->middleware(['site:platform', 'throttle:600,1'])->name('webhooks.inbound.email');
Route::post('webhooks/inbound/ses-events', SesEventsController::class)->middleware(['site:platform', 'throttle:600,1'])->name('webhooks.ses.events'); // Sprint 33.6
Route::post('webhooks/portals/domain/{token}', DomainEnquiryController::class)->middleware(['site:platform', 'throttle:120,1'])->name('webhooks.domain');
Route::get('media/{path}', MediaController::class)->where('path', '.*')->middleware('signed')->name('media.show');
Route::get('email/unsubscribe/{user}', UnsubscribeController::class)->middleware('signed')->name('email.unsubscribe');

Route::middleware(['auth'])->group(function () {
    // Academy videos on the droplet store (Sprint 42.4; Spaces serves them from its CDN instead).
    Route::get('academy-media/{path}', AcademyMediaController::class)->where('path', '[A-Za-z0-9/_.-]+')->name('academy.media');
    Route::middleware('tool:mailbox')->group(fn () => MailboxController::routes()); // the agent's own Gmail or Microsoft 365 (Sprint 33.6); switchable (Sprint 33.9)
    // Agents' own calendars (Sprint 14.4)
    Route::get('calendar/{provider}/connect', [CalendarController::class, 'connect'])->where('provider', 'google|microsoft')->middleware('throttle:10,1')->name('calendar.connect');
    Route::get('calendar/{provider}/callback', [CalendarController::class, 'callback'])->where('provider', 'google|microsoft')->name('calendar.callback');
    Route::delete('calendar/{provider}', [CalendarController::class, 'destroy'])->where('provider', 'google|microsoft')->name('calendar.destroy');
    Route::get('dashboard', HomeController::class)->name('dashboard');
    // The page after an agency signs up (Sprint 51.6): shown before the email is confirmed, which it asks for.
    Route::get('agency/welcome', [SetupController::class, 'welcome'])->middleware('area:agency')->name('agency.welcome');

    Route::post('agencies/{agency}/switch', SwitchAgencyController::class)->name('agencies.switch');
    Route::get('invoices/{invoice}/pdf', InvoiceController::class)->name('invoices.pdf');
});

// Sprint 72.5: the Property Card helper's page: no account, chosen rooms only, noindex.
HelperController::routes();

Route::middleware(['auth', 'verified'])->group(function () {
    NotificationsController::routes(); // the notification bell (Sprint 14.7)
    Route::post('feedback', [FeedbackController::class, 'store'])->middleware('throttle:10,1')->name('feedback.store'); // beta feedback (Sprint 22.4)
    Route::get('search', SearchController::class)->middleware('throttle:90,1')->name('search');
    Route::post('tours/{tour}/seen', [ToursController::class, 'seen'])->name('tours.seen');
    // Sprint 72.5: a helper's link, no account needed (outside this auth group, below)
    // Sprint 72.1: one card's pages sit outside the seller gate, so anyone but the owner (staff and HQ too) gets 404.
    Route::prefix('seller')->name('seller.')->group(fn () => PropertyCardController::cardRoutes());
    Route::get('seller', SellerHomeController::class)->middleware('area:seller')->name('seller.home');
    Route::middleware('area:seller')->prefix('seller')->name('seller.')->group(function () {
        CoachController::routes('seller'); // the price and speed coach (Sprint 16.1)
        Route::post('agent/switch', [YourAgentController::class, 'switch'])->middleware('throttle:5,60')->name('agent.switch'); // Sprint 70.2
        PhoneLineController::routes('seller');
        PropertyCardController::routes(); // the Property Card (Sprint 72.1)
        RentalApplicationsController::routes('seller'); // Sprint 17.3 // the AI phone line (Sprint 16.2)
        Route::get('listings/{listing}/package', [SellerCheckoutController::class, 'show'])->name('package');
        Route::get('listings/{listing}/contract', [SellerContractController::class, 'show'])->name('listings.contract'); // Sprint 17.1
        Route::put('listings/{listing}/contract', [SellerContractController::class, 'details'])->middleware('throttle:20,60')->name('listings.contract.details');
        Route::post('listings/{listing}/checkout', [SellerCheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout');
        Route::post('listings/{listing}/quote', [SellerCheckoutController::class, 'quote'])->middleware('throttle:checkout')->name('quote');
        Route::get('orders/{order}', [SellerCheckoutController::class, 'order'])->name('order');
        Route::post('orders/{order}/pay', [SellerCheckoutController::class, 'payFee'])->middleware('throttle:checkout')->name('orders.pay'); // Sprint 15C.4: a success fee
        Route::get('receipts', [SellerCheckoutController::class, 'receipts'])->name('receipts');
        Route::get('inbox', [InboxController::class, 'index'])->defaults('area', 'seller')->name('inbox.index');
        IdeasController::routes('seller'); // ideas, problems and What's new (Sprint 35.1)
        Route::get('inspections', [InspectionsController::class, 'index'])->defaults('area', 'seller')->name('inspections.index');
        Route::get('listings/{listing}/inspection-report', [InspectionsController::class, 'report'])->defaults('area', 'seller')->where('listing', '[0-9a-z]{26}')->name('inspections.report');
        Route::post('listings/{listing}/inspection-report/share', [InspectionsController::class, 'shareReport'])->defaults('area', 'seller')->where('listing', '[0-9a-z]{26}')->middleware('throttle:10,1')->name('inspections.report.share');
        LegalController::routes('seller');
        BriefAnswersController::routes('seller');
        ListingBuyersController::routes('seller');
        Route::get('documents', SellerDocumentsController::class)->name('documents');
        BuyerLeadsController::routes('seller'); // buyer leads and reports (Sprint 47.4)
        Route::post('inspections', [InspectionsController::class, 'store'])->defaults('area', 'seller')->middleware('throttle:30,1')->name('inspections.store');
        Route::post('inspections/windows/{window}/withdraw', [InspectionsController::class, 'withdrawWindow'])->defaults('area', 'seller')->where('window', '[a-z0-9]{12}')->name('inspections.windows.withdraw'); // Sprint 47.1
        Route::get('inspections/{inspection}', [InspectionsController::class, 'show'])->defaults('area', 'seller')->whereNumber('inspection')->name('inspections.show');
        Route::patch('inspections/{inspection}', [InspectionsController::class, 'update'])->defaults('area', 'seller')->whereNumber('inspection')->name('inspections.update');
        Route::post('inspections/{inspection}/check-in', [InspectionsController::class, 'checkIn'])->defaults('area', 'seller')->whereNumber('inspection')->middleware('throttle:120,1')->name('inspections.check-in');
        Route::match(['get', 'post'], 'inspections/{inspection}/kiosk', [InspectionsController::class, 'kiosk'])->defaults('area', 'seller')->whereNumber('inspection')->name('inspections.kiosk');
        Route::post('inspections/{inspection}/kiosk/exit', [InspectionsController::class, 'exitKiosk'])->defaults('area', 'seller')->whereNumber('inspection')->middleware('throttle:10,1')->name('inspections.kiosk.exit');
        Route::patch('inspection-attendances/{attendance}', [InspectionsController::class, 'attendance'])->defaults('area', 'seller')->name('inspections.attendance');
        Route::post('inspection-attendances/{attendance}/voice', [InspectionsController::class, 'attendanceVoice'])->defaults('area', 'seller')->whereNumber('attendance')->middleware('throttle:20,1')->name('inspections.attendance.voice'); // Sprint 45.3
        Route::get('inspection-attendances/{attendance}/voice/{job}', [InspectionsController::class, 'attendanceVoiceResult'])->defaults('area', 'seller')->whereNumber('attendance')->where('job', '[A-Za-z0-9_-]{1,120}')->middleware('throttle:60,1')->name('inspections.attendance.voice.result');
        Route::patch('inspection-bookings/{booking}', [InspectionsController::class, 'booking'])->defaults('area', 'seller')->name('inspections.booking');
        Route::post('inspection-requests/{inspectionRequest}/accept', [InspectionsController::class, 'acceptRequest'])->defaults('area', 'seller')->name('inspections.request.accept');
        Route::post('inspection-requests/{inspectionRequest}/decline', [InspectionsController::class, 'declineRequest'])->defaults('area', 'seller')->name('inspections.request.decline');
        Route::get('inbox/{conversation}', [InboxController::class, 'show'])->defaults('area', 'seller')->whereNumber('conversation')->name('inbox.show');
        Route::post('inbox/{conversation}/reply', [InboxController::class, 'reply'])->defaults('area', 'seller')->middleware('throttle:60,1')->name('inbox.reply');
        ReportController::inboxRoutes('seller'); // report a message (Sprint 17.6)
        Route::post('inbox/{conversation}/note', [InboxController::class, 'note'])->defaults('area', 'seller')->middleware('throttle:60,1')->name('inbox.note');
        Route::patch('inbox/{conversation}', [InboxController::class, 'update'])->defaults('area', 'seller')->name('inbox.update');
        Route::post('inbox/{conversation}/take-over', [InboxController::class, 'takeOver'])->defaults('area', 'seller')->name('inbox.take-over');
        Route::get('offers', [OffersController::class, 'index'])->defaults('area', 'seller')->name('offers.index');
        Route::post('offers', [OffersController::class, 'store'])->defaults('area', 'seller')->middleware('throttle:60,1')->name('offers.store');
        Route::put('listings/{listing}/offer-settings', [OffersController::class, 'settings'])->defaults('area', 'seller')->where('listing', '[0-9a-z]{26}')->name('offers.settings');
        Route::get('offers/{listing}', [OfferRoomController::class, 'show'])->defaults('area', 'seller')->where('listing', '[0-9a-z]{26}')->name('offers.room');
        Route::get('offers/{listing}/register.pdf', [OfferRoomController::class, 'register'])->defaults('area', 'seller')->where('listing', '[0-9a-z]{26}')->name('offers.register');
        Route::post('offers/{listing}/round', [OfferRoomController::class, 'round'])->defaults('area', 'seller')->where('listing', '[0-9a-z]{26}')->middleware('throttle:20,1')->name('offers.round');
        Route::put('offers/{listing}/room-settings', [OfferRoomController::class, 'settings'])->defaults('area', 'seller')->where('listing', '[0-9a-z]{26}')->name('offers.room-settings');
        Route::put('offers/{listing}/price', [OfferRoomController::class, 'price'])->defaults('area', 'seller')->where('listing', '[0-9a-z]{26}')->name('offers.price');
        Route::post('offer-responses/{offer}', [OfferRoomController::class, 'respond'])->defaults('area', 'seller')->whereNumber('offer')->middleware('throttle:60,1')->name('offers.respond');
        Route::post('offer-counters/{offer}', [OfferRoomController::class, 'counter'])->defaults('area', 'seller')->whereNumber('offer')->middleware('throttle:60,1')->name('offers.counter');
        Route::post('offer-fell-through/{offer}', [OfferRoomController::class, 'fellThrough'])->defaults('area', 'seller')->whereNumber('offer')->name('offers.fell-through');
        Route::put('assistant', [InboxController::class, 'assistant'])->defaults('area', 'seller')->name('assistant.update');
        Route::post('saved-replies', [InboxController::class, 'storeReply'])->defaults('area', 'seller')->name('saved-replies.store');
        Route::delete('saved-replies/{reply}', [InboxController::class, 'destroyReply'])->defaults('area', 'seller')->name('saved-replies.destroy');
        Route::get('socialrealestate/connect', [SreConnectController::class, 'start'])->defaults('area', 'seller')->name('sre.connect');
        Route::get('socialrealestate/callback', [SreConnectController::class, 'callback'])->defaults('area', 'seller')->name('sre.callback');
        Route::get('socialrealestate/join', [SreConnectController::class, 'join'])->defaults('area', 'seller')->name('sre.join');
        Route::delete('socialrealestate', [SreConnectController::class, 'disconnect'])->defaults('area', 'seller')->name('sre.disconnect');
        Route::get('studio', SellerStudioEntryController::class)->name('studio'); // Sprint 21.1
        Route::get('listings/{listing}/edit', [SellerStudioController::class, 'edit'])->name('listings.edit');
        Route::post('listings/{listing}/media', [SellerStudioController::class, 'mediaStore'])->middleware('throttle:studio')->name('listings.media.store');
        Route::post('listings/{listing}/media/links', [SellerStudioController::class, 'mediaLink'])->middleware('throttle:studio')->name('listings.media.link');
        Route::put('listings/{listing}/media/order', [SellerStudioController::class, 'mediaOrder'])->middleware('throttle:studio')->name('listings.media.order');
        Route::post('listings/{listing}/privacy-consent', [SellerHomeController::class, 'privacyConsent'])->where('listing', '[0-9a-z]{26}')->middleware('throttle:10,1')->name('listings.privacy-consent'); // Sprint 71.5
        Route::post('listings/{listing}/private-number/forward', [SellerHomeController::class, 'forwardTexts'])->where('listing', '[0-9a-z]{26}')->middleware('throttle:20,1')->name('listings.private-number.forward'); // Sprint 73.2
        Route::post('listings/{listing}/private-number/try', [SellerHomeController::class, 'tryPrivateText'])->where('listing', '[0-9a-z]{26}')->middleware('throttle:10,1')->name('listings.private-number.try'); // Sprint 71.5, demo only
        Route::post('listings/{listing}/live-seen', [SellerHomeController::class, 'liveSeen'])->where('listing', '[0-9a-z]{26}')->middleware('throttle:30,1')->name('listings.live-seen'); // Sprint 71.4
        Route::put('listings/{listing}/extra-portals', [SellerStudioController::class, 'extraPortals'])->middleware('throttle:studio')->name('listings.extra-portals'); // Sprint 71.3
        Route::get('listings/{listing}/media', [SellerStudioController::class, 'mediaIndex'])->name('listings.media.index');
        Route::post('listings/{listing}/media/recommended-order', [SellerStudioController::class, 'mediaRecommendedOrder'])->middleware('throttle:studio')->name('listings.media.recommended');
        Route::patch('listings/{listing}/media/{media}', [SellerStudioController::class, 'mediaUpdate'])->middleware('throttle:studio')->name('listings.media.update');
        Route::delete('listings/{listing}/media/{media}', [SellerStudioController::class, 'mediaDestroy'])->middleware('throttle:studio')->name('listings.media.destroy');
        Route::post('listings/{listing}/media/{media}/enhance', [SellerStudioController::class, 'mediaEnhance'])->middleware('throttle:studio')->name('listings.media.enhance'); // Sprint 44.1
        Route::post('listings/{listing}/media/{media}/original', [SellerStudioController::class, 'mediaOriginal'])->middleware('throttle:studio')->name('listings.media.original');
        Route::post('listings/{listing}/ai/photos', [SellerStudioController::class, 'aiPhotos'])->middleware('throttle:checkout')->name('listings.ai.photos');
        Route::post('listings/{listing}/ai/suggestions/{suggestion}', [SellerStudioController::class, 'aiAnswer'])->middleware('throttle:studio')->name('listings.ai.answer');
        Route::post('listings/{listing}/ai/write', [SellerStudioController::class, 'aiWrite'])->middleware('throttle:checkout')->name('listings.ai.write');
        Route::post('listings/{listing}/ai/draft', [SellerStudioController::class, 'aiDraft'])->middleware('throttle:checkout')->name('listings.ai.draft'); // Sprint 74
        Route::post('listings/{listing}/ai/draft/check', [SellerStudioController::class, 'aiDraftCheck'])->middleware('throttle:studio')->name('listings.ai.draft.check');
        Route::post('listings/{listing}/ai/draft/change', [SellerStudioController::class, 'aiDraftChange'])->middleware('throttle:checkout')->name('listings.ai.draft.change');
        Route::get('listings/{listing}/preview', [SellerStudioController::class, 'preview'])->name('listings.preview'); // Sprint 44.3
        Route::get('listings/{listing}/preview/photos', [SellerStudioController::class, 'previewPhotos'])->name('listings.preview.photos'); // Sprint 71.9
        Route::post('listings/{listing}/preview-link', [SellerStudioController::class, 'previewLink'])->middleware('throttle:20,60')->name('listings.preview-link');
        Route::post('listings/{listing}/ai/voice', [SellerStudioController::class, 'aiVoice'])->middleware('throttle:10,1')->name('listings.ai.voice'); // Sprint 44.2
        Route::get('listings/{listing}/ai/voice/{job}', [SellerStudioController::class, 'aiVoiceResult'])->where('job', '[A-Za-z0-9_-]{1,120}')->middleware('throttle:60,1')->name('listings.ai.voice.result');
        Route::patch('listings/{listing}', [SellerStudioController::class, 'update'])->middleware('throttle:studio')->name('listings.update');
        Route::post('listings/{listing}/status', [SellerStudioController::class, 'changeStatus'])->middleware('throttle:studio')->name('listings.status');
        Route::get('listings/{listing}/marketing', [SellerStudioController::class, 'marketing'])->name('listings.marketing');
        Route::post('listings/{listing}/marketing', [SellerStudioController::class, 'marketingGenerate'])->middleware('throttle:checkout')->name('listings.marketing.generate');
        Route::post('listings/{listing}/marketing/captions', [SellerStudioController::class, 'marketingCaptions'])->middleware('throttle:10,60')->name('listings.marketing.captions'); // Sprint 46.1
        Route::post('listings/{listing}/marketing/reel', [SellerStudioController::class, 'marketingReel'])->middleware('throttle:10,60')->name('listings.marketing.reel'); // Sprint 16.4
        Route::put('listings/{listing}/marketing/reel', [SellerStudioController::class, 'marketingReelSettings'])->middleware('throttle:20,60')->name('listings.marketing.reel.settings'); // Sprint 46.2
        SellerStudioController::languageRoutes(SellerStudioController::class); // other languages (Sprint 18.5)
        Route::post('listings/{listing}/submit', SubmitListingController::class)->middleware('throttle:checkout')->name('submit');
    });
    Route::get('buyer', BuyerHomeController::class)->middleware('area:buyer')->name('buyer.home');
    Route::get('get-help', [SellerHelpController::class, 'index'])->name('help.index');
    Route::get('get-help/full-service', [FullServiceController::class, 'index'])->name('help.full-service');
    Route::post('get-help/full-service', [FullServiceController::class, 'store'])->middleware('throttle:10,1')->name('help.full-service.store');
    Route::post('get-help/full-service/{move}/cancel', [FullServiceController::class, 'cancel'])->whereNumber('move')->name('help.full-service.cancel');
    Route::post('get-help/tasks', [SellerHelpController::class, 'book'])->middleware('throttle:20,1')->name('help.book');
    Route::get('get-help/tasks/{task}', [SellerHelpController::class, 'show'])->whereNumber('task')->name('help.show');
    Route::post('get-help/tasks/{task}/card', [SellerHelpController::class, 'card'])->whereNumber('task')->name('help.card');
    Route::get('get-help/tasks/{task}/card/return', [SellerHelpController::class, 'cardReturned'])->whereNumber('task')->name('help.card.return');
    Route::post('get-help/tasks/{task}/confirm', [SellerHelpController::class, 'confirm'])->whereNumber('task')->middleware('throttle:10,1')->name('help.confirm');
    Route::post('get-help/tasks/{task}/cancel', [SellerHelpController::class, 'cancel'])->whereNumber('task')->name('help.cancel');
    Route::post('get-help/tasks/{task}/messages', [SellerHelpController::class, 'message'])->whereNumber('task')->middleware('throttle:30,1')->name('help.message');
    Route::post('get-help/tasks/{task}/dispute', [SellerHelpController::class, 'dispute'])->whereNumber('task')->middleware('throttle:5,1')->name('help.dispute');
    Route::post('get-help/tasks/{task}/review', [SellerHelpController::class, 'review'])->whereNumber('task')->middleware('throttle:5,1')->name('help.review');
    Route::post('get-help/tasks/{task}/approve', [SellerHelpController::class, 'approve'])->whereNumber('task')->name('help.approve');
    Route::post('get-help/tasks/{task}/suggestion/{offer}', [SellerHelpController::class, 'suggestion'])->whereNumber('task')->whereNumber('offer')->name('help.suggestion');
    Route::get('get-help/tasks/{task}/photo', [SellerHelpController::class, 'photo'])->whereNumber('task')->name('help.photo');
    Route::post('saved-homes', [SavedHomesController::class, 'toggle'])->middleware('throttle:60,1')->name('saved-homes.toggle');
    Route::get('saved-homes/{listing}/save', [SavedHomesController::class, 'saveAndReturn'])->where('listing', '[0-9a-z]{26}')->name('saved-homes.save');
    Route::middleware('area:buyer')->prefix('buyer')->name('buyer.')->group(function () {
        Route::get('search', BuyerSearchController::class)->middleware('throttle:60,1')->name('search');
        Route::get('saved', [SavedHomesController::class, 'index'])->name('saved');
        Route::get('briefs', [BuyerBriefsController::class, 'index'])->name('briefs');
        Route::post('briefs', [BuyerBriefsController::class, 'store'])->middleware('throttle:10,1')->name('briefs.store');
        Route::put('briefs/{brief}', [BuyerBriefsController::class, 'update'])->whereNumber('brief')->name('briefs.update');
        Route::post('briefs/{brief}/renew', [BuyerBriefsController::class, 'renew'])->whereNumber('brief')->name('briefs.renew');
        Route::post('briefs/{brief}/pause', [BuyerBriefsController::class, 'pause'])->whereNumber('brief')->name('briefs.pause');
        Route::delete('briefs/{brief}', [BuyerBriefsController::class, 'destroy'])->whereNumber('brief')->name('briefs.destroy');
        Route::post('brief-replies/{reply}/accept', [BuyerBriefsController::class, 'accept'])->whereNumber('reply')->middleware('throttle:20,1')->name('briefs.accept');
        Route::post('brief-replies/{reply}/decline', [BuyerBriefsController::class, 'decline'])->whereNumber('reply')->name('briefs.decline');
        Route::post('brief-replies/{reply}/report', [BuyerBriefsController::class, 'report'])->whereNumber('reply')->middleware('throttle:10,1')->name('briefs.report');
        Route::get('suburb-suggestions', [BuyerAlertController::class, 'suburbs'])->middleware('throttle:address-lookup')->name('suburbs');
        Route::put('saved/{saved}', [SavedHomesController::class, 'update'])->whereNumber('saved')->name('saved.update');
        Route::delete('saved/{saved}', [SavedHomesController::class, 'destroy'])->whereNumber('saved')->name('saved.destroy');
        Route::get('alerts', [AlertsController::class, 'index'])->name('alerts');
        Route::post('alerts', [AlertsController::class, 'store'])->middleware('throttle:30,1')->name('alerts.store');
        Route::post('alerts/understand', [AlertsController::class, 'understand'])->middleware('throttle:10,1')->name('alerts.understand');
        Route::put('alerts/{search}', [AlertsController::class, 'update'])->whereNumber('search')->name('alerts.update');
        Route::post('alerts/{search}/stop', [AlertsController::class, 'stop'])->whereNumber('search')->name('alerts.stop');
        Route::post('alerts/{search}/restart', [AlertsController::class, 'restart'])->whereNumber('search')->name('alerts.restart');
        Route::delete('alerts/{search}', [AlertsController::class, 'destroy'])->whereNumber('search')->name('alerts.destroy');
        Route::post('push-subscriptions', [AlertsController::class, 'subscribe'])->middleware('throttle:10,1')->name('push.subscribe');
        Route::delete('push-subscriptions', [AlertsController::class, 'unsubscribe'])->name('push.unsubscribe');
    });
    Route::middleware('area:buyer')->prefix('buyer')->name('buyer.')->controller(BuyerAccountController::class)->group(function () {
        Route::get('offers', 'offers')->name('offers');
        Route::get('inspections', 'inspections')->name('inspections');
        Route::get('ready', 'ready')->name('ready');
        Route::put('ready', 'update')->name('ready.update');
        Route::post('ready/mobile-code', 'mobileCode')->middleware('throttle:5,10')->name('ready.mobile-code');
        Route::post('ready/mobile', 'verifyMobile')->middleware('throttle:10,1')->name('ready.mobile');
        Route::post('ready/stop-emails', 'stopEmails')->name('ready.stop-emails');
        Route::post('ready/resume-emails', 'resumeEmails')->name('ready.resume-emails');
        Route::get('ready/my-data.json', 'export')->middleware('throttle:5,1')->name('ready.export');
        Route::delete('account', 'destroy')->middleware('throttle:5,1')->name('account.destroy');
    });
    // Outside referral partners (Sprint 40.4): anyone signed in can join; the area opens once they have.
    Route::post('partners/join', [PublicPartnersController::class, 'join'])->middleware('throttle:5,1')->name('partners.join.signed-in');
    Route::middleware('area:partner')->prefix('partner')->name('partner-area.')->group(function () {
        PartnerDashboardController::routes('partner');
    });
    // Template designers (Sprint 12.3): anyone signed in can apply; the area opens once they have.
    Route::get('designer/apply', [DesignerController::class, 'apply'])->name('designer.apply');
    Route::post('designer/apply', [DesignerController::class, 'store'])->middleware('throttle:5,1')->name('designer.apply.store');
    Route::middleware('area:designer')->prefix('designer')->name('designer.')->group(function () {
        Route::get('/', [DesignerController::class, 'home'])->name('home');
        Route::post('payouts', [DesignerController::class, 'payouts'])->middleware('throttle:10,1')->name('payouts');
        Route::get('payouts/return', [DesignerController::class, 'payoutsReturn'])->name('payouts.return');
        Route::post('templates', [DesignerController::class, 'create'])->middleware('throttle:30,1')->name('templates.create');
        Route::get('templates/{template}', [DesignerController::class, 'edit'])->whereNumber('template')->name('templates.edit');
        Route::put('templates/{template}', [DesignerController::class, 'update'])->whereNumber('template')->middleware('throttle:60,1')->name('templates.update');
        Route::post('templates/{template}/submit', [DesignerController::class, 'submit'])->whereNumber('template')->name('templates.submit');
        Route::post('templates/{template}/copy', [DesignerController::class, 'copy'])->whereNumber('template')->name('templates.copy');
        Route::get('templates/{template}/preview', [DesignerController::class, 'preview'])->whereNumber('template')->middleware('throttle:120,1')->name('templates.preview');
    });
    Route::get('agent', AgentHomeController::class)->middleware('area:agent')->name('agent.home');
    Route::middleware('area:agent')->prefix('agent')->name('agent.')->group(function () {
        // The agent's plan and, when they pay for it, their card (Sprint 51.5).
        Route::get('my-plan', [AgentPlanController::class, 'show'])->name('my-plan');
        Route::post('my-plan/checkout', [AgentPlanController::class, 'checkout'])->middleware('throttle:10,1')->name('my-plan.checkout');
        Route::post('my-plan/card', [AgentPlanController::class, 'card'])->middleware('throttle:10,1')->name('my-plan.card');
        Route::middleware('tool:contacts')->group(fn () => AgentContactsController::routes()); // contacts, timelines and who to call (Sprint 33.1); switchable (Sprint 33.9)
        ContactExportController::routes(); // a copy of their private contacts, with the principal's approval (Sprint 33.9)
        Route::middleware('tool:website')->group(fn () => AgentWebsiteBuilderController::routes()); // every agent's own website in the builder (Sprint 33.2); switchable (Sprint 33.9)
        Route::middleware('tool:booking')->group(fn () => AgentBookingsController::routes()); // booking times and bookings (Sprint 33.3); switchable (Sprint 33.9)
        Route::middleware('tool:plans')->group(fn () => PlansController::routes('agent')); // follow-up plans (Sprint 33.4); switchable (Sprint 33.9)
        Route::middleware('tool:newsletters')->group(fn () => NewslettersController::routes('agent')); // newsletters and the monthly market update (Sprint 33.5); switchable (Sprint 33.9)
        Route::middleware('tool:goals')->group(fn () => GoalsController::agentRoutes()); // the agent's own monthly goals (Sprint 33.7); switchable (Sprint 33.9)
        Route::middleware('tool:ads')->group(fn () => AdsController::routes('agent')); // paid ads (Sprint 33.8); switchable (Sprint 33.9)
        TasksController::routes('agent'); // Sprint 14.4
        CopilotController::routes('agent'); // Sprint 14.5
        PartnerDashboardController::routes('agent'); // refer and earn (Sprint 40)
        AcademyController::routes('agent'); // the Academy (Sprint 41)
        CoachController::routes('agent'); // Sprint 16.1
        PhoneLineController::routes('agent');
        RentalApplicationsController::routes('agent'); // Sprint 17.3 // Sprint 16.2
        NetworkMembershipController::routes(); // my network membership (Sprint 18.1)
        AgentWebsiteController::routes(); // my website (Sprint 18.2)
        ServicesController::routes(); // services and fees for verified sellers (Sprint 35.6)
        AgentReferralsController::routes(); // referrals and earnings (Sprint 18.3)
        AgentProjectsController::routes(); // project stock (Sprint 18.4)
        AgencyHelpJobsController::routes('agent', 'jobs');
        AgentAppraisalRequestsController::routes(); // match me with agents (Sprint 29.5)
        SreAgentAccountController::agentRoutes(); // my socialrealestate.ai account (Sprint 31.3)
        SreConnectionController::agentRoutes(); // Sprint 63.2: connect my own listings to socialrealestate.ai
        DealsController::routes('agent');
        NewLeadsController::routes('agent'); // Sprint 50.4
        QuickAddController::routes('agent'); // Sprint 50.7
        ProposalsController::routes('agent');
        AuthoritiesController::routes('agent');
        VendorReportsController::routes('agent');
        Route::get('listings', ListingsController::class)->defaults('area', 'agent')->name('listings.index');
        NewSaleListingController::routes('agent'); // start a sale listing (Sprint 48.25)
        AgentStudioController::studioRoutes(AgentStudioController::class); // agents edit the listings they lead (Sprint 24.2)
        Route::post('availability', [RoutingController::class, 'availability'])->name('availability');
        Route::get('scorecard', AgentScorecardController::class)->name('scorecard');
        Route::get('brand', [AgentBrandController::class, 'show'])->name('brand');
        CampaignController::routes('agent');
        Route::post('brand', [AgentBrandController::class, 'update'])->middleware('throttle:20,1')->name('brand.update');
        Route::get('inbox', [InboxController::class, 'index'])->defaults('area', 'agent')->name('inbox.index');
        IdeasController::routes('agent'); // ideas, problems and What's new (Sprint 35.1)
        McsController::routes('agent'); // Build your idea with MCS (Sprint 35.3)
        Route::get('inspections', [InspectionsController::class, 'index'])->defaults('area', 'agent')->name('inspections.index');
        Route::get('listings/{listing}/inspection-report', [InspectionsController::class, 'report'])->defaults('area', 'agent')->where('listing', '[0-9a-z]{26}')->name('inspections.report');
        Route::post('listings/{listing}/inspection-report/share', [InspectionsController::class, 'shareReport'])->defaults('area', 'agent')->where('listing', '[0-9a-z]{26}')->middleware('throttle:10,1')->name('inspections.report.share');
        LegalController::routes('agent');
        ListingBuyersController::routes('agent');
        BuyerLeadsController::routes('agent'); // buyer leads and reports (Sprint 47.4)
        Route::post('inspections', [InspectionsController::class, 'store'])->defaults('area', 'agent')->middleware('throttle:30,1')->name('inspections.store');
        Route::post('inspections/windows/{window}/withdraw', [InspectionsController::class, 'withdrawWindow'])->defaults('area', 'agent')->where('window', '[a-z0-9]{12}')->name('inspections.windows.withdraw'); // Sprint 47.1
        Route::put('inspections/listings/{listing}/seller-times', [InspectionsController::class, 'sellerTimes'])->defaults('area', 'agent')->where('listing', '[0-9a-z]{26}')->name('inspections.seller-times'); // Sprint 47.1
        Route::get('inspections/{inspection}', [InspectionsController::class, 'show'])->defaults('area', 'agent')->whereNumber('inspection')->name('inspections.show');
        Route::patch('inspections/{inspection}', [InspectionsController::class, 'update'])->defaults('area', 'agent')->whereNumber('inspection')->name('inspections.update');
        Route::post('inspections/{inspection}/check-in', [InspectionsController::class, 'checkIn'])->defaults('area', 'agent')->whereNumber('inspection')->middleware('throttle:120,1')->name('inspections.check-in');
        Route::match(['get', 'post'], 'inspections/{inspection}/kiosk', [InspectionsController::class, 'kiosk'])->defaults('area', 'agent')->whereNumber('inspection')->name('inspections.kiosk');
        Route::post('inspections/{inspection}/kiosk/exit', [InspectionsController::class, 'exitKiosk'])->defaults('area', 'agent')->whereNumber('inspection')->middleware('throttle:10,1')->name('inspections.kiosk.exit');
        Route::patch('inspection-attendances/{attendance}', [InspectionsController::class, 'attendance'])->defaults('area', 'agent')->name('inspections.attendance');
        Route::post('inspection-attendances/{attendance}/voice', [InspectionsController::class, 'attendanceVoice'])->defaults('area', 'agent')->whereNumber('attendance')->middleware('throttle:20,1')->name('inspections.attendance.voice'); // Sprint 45.3
        Route::get('inspection-attendances/{attendance}/voice/{job}', [InspectionsController::class, 'attendanceVoiceResult'])->defaults('area', 'agent')->whereNumber('attendance')->where('job', '[A-Za-z0-9_-]{1,120}')->middleware('throttle:60,1')->name('inspections.attendance.voice.result');
        Route::patch('inspection-bookings/{booking}', [InspectionsController::class, 'booking'])->defaults('area', 'agent')->name('inspections.booking');
        Route::post('inspection-requests/{inspectionRequest}/accept', [InspectionsController::class, 'acceptRequest'])->defaults('area', 'agent')->name('inspections.request.accept');
        Route::post('inspection-requests/{inspectionRequest}/decline', [InspectionsController::class, 'declineRequest'])->defaults('area', 'agent')->name('inspections.request.decline');
        Route::get('inbox/{conversation}', [InboxController::class, 'show'])->defaults('area', 'agent')->whereNumber('conversation')->name('inbox.show');
        Route::post('inbox/{conversation}/reply', [InboxController::class, 'reply'])->defaults('area', 'agent')->middleware('throttle:60,1')->name('inbox.reply');
        ReportController::inboxRoutes('agent'); // report a message (Sprint 17.6)
        Route::post('inbox/{conversation}/note', [InboxController::class, 'note'])->defaults('area', 'agent')->middleware('throttle:60,1')->name('inbox.note');
        Route::patch('inbox/{conversation}', [InboxController::class, 'update'])->defaults('area', 'agent')->name('inbox.update');
        Route::post('inbox/{conversation}/take-over', [InboxController::class, 'takeOver'])->defaults('area', 'agent')->name('inbox.take-over');
        Route::get('offers', [OffersController::class, 'index'])->defaults('area', 'agent')->name('offers.index');
        Route::post('offers', [OffersController::class, 'store'])->defaults('area', 'agent')->middleware('throttle:60,1')->name('offers.store');
        Route::put('listings/{listing}/offer-settings', [OffersController::class, 'settings'])->defaults('area', 'agent')->where('listing', '[0-9a-z]{26}')->name('offers.settings');
        Route::get('offers/{listing}', [OfferRoomController::class, 'show'])->defaults('area', 'agent')->where('listing', '[0-9a-z]{26}')->name('offers.room');
        Route::get('offers/{listing}/register.pdf', [OfferRoomController::class, 'register'])->defaults('area', 'agent')->where('listing', '[0-9a-z]{26}')->name('offers.register');
        Route::post('offers/{listing}/round', [OfferRoomController::class, 'round'])->defaults('area', 'agent')->where('listing', '[0-9a-z]{26}')->middleware('throttle:20,1')->name('offers.round');
        Route::put('offers/{listing}/room-settings', [OfferRoomController::class, 'settings'])->defaults('area', 'agent')->where('listing', '[0-9a-z]{26}')->name('offers.room-settings');
        Route::put('offers/{listing}/price', [OfferRoomController::class, 'price'])->defaults('area', 'agent')->where('listing', '[0-9a-z]{26}')->name('offers.price');
        Route::post('offer-responses/{offer}', [OfferRoomController::class, 'respond'])->defaults('area', 'agent')->whereNumber('offer')->middleware('throttle:60,1')->name('offers.respond');
        Route::post('offer-counters/{offer}', [OfferRoomController::class, 'counter'])->defaults('area', 'agent')->whereNumber('offer')->middleware('throttle:60,1')->name('offers.counter');
        Route::post('offer-fell-through/{offer}', [OfferRoomController::class, 'fellThrough'])->defaults('area', 'agent')->whereNumber('offer')->name('offers.fell-through');
        Route::put('offers/{listing}/vendor', [OfferRoomController::class, 'vendor'])->defaults('area', 'agent')->where('listing', '[0-9a-z]{26}')->name('offers.vendor');
        Route::put('assistant', [InboxController::class, 'assistant'])->defaults('area', 'agent')->name('assistant.update');
        Route::post('saved-replies', [InboxController::class, 'storeReply'])->defaults('area', 'agent')->name('saved-replies.store');
        Route::delete('saved-replies/{reply}', [InboxController::class, 'destroyReply'])->defaults('area', 'agent')->name('saved-replies.destroy');
    });
    Route::get('agency', AgencyHomeController::class)->middleware('area:agency')->name('agency.home');

    Route::middleware('area:agency')->prefix('agency')->name('agency.')->group(function () {
        PlansController::routes('agency'); // follow-up plans: approve wording, switch on or off (Sprint 33.4)
        NewslettersController::routes('agency'); // newsletters; approve the market update template (Sprint 33.5)
        AgentNumbersController::routes(); // agents' own text numbers (Sprint 33.6)
        GoalsController::agencyRoutes(); // the team's goals and results (Sprint 33.7)
        AdsController::routes('agency'); // paid ads: approve, own accounts (Sprint 33.8)
        AgentToolsController::routes(); // switches, limits, approvals, oversight, leavers (Sprint 33.9)
        TasksController::routes('agency'); // Sprint 14.4
        CopilotController::routes('agency'); // Sprint 14.5
        PartnerDashboardController::routes('agency'); // refer and earn (Sprint 40)
        AcademyController::routes('agency'); // the Academy (Sprint 41)
        CoachController::routes('agency'); // Sprint 16.1
        PhoneLineController::routes('agency');
        RentalApplicationsController::routes('agency'); // Sprint 17.3
        NewRentalController::routes('agency'); // Sprint 16.2
        Route::get('setup', [SetupController::class, 'show'])->name('setup');
        Route::get('inbox', [InboxController::class, 'index'])->defaults('area', 'agency')->name('inbox.index');
        IdeasController::routes('agency'); // ideas, problems and What's new (Sprint 35.1)
        McsController::routes('agency'); // Build your idea with MCS (Sprint 35.3)
        Route::get('inspections', [InspectionsController::class, 'index'])->defaults('area', 'agency')->name('inspections.index');
        Route::get('listings/{listing}/inspection-report', [InspectionsController::class, 'report'])->defaults('area', 'agency')->where('listing', '[0-9a-z]{26}')->name('inspections.report');
        Route::post('listings/{listing}/inspection-report/share', [InspectionsController::class, 'shareReport'])->defaults('area', 'agency')->where('listing', '[0-9a-z]{26}')->middleware('throttle:10,1')->name('inspections.report.share');
        LegalController::routes('agency');
        ListingBuyersController::routes('agency');
        Route::get('demand', AgencyDemandController::class)->name('demand');
        BriefAnswersController::routes('agency');
        BuyerLeadsController::routes('agency'); // buyer leads and reports (Sprint 47.4)
        Route::post('inspections', [InspectionsController::class, 'store'])->defaults('area', 'agency')->middleware('throttle:30,1')->name('inspections.store');
        Route::post('inspections/windows/{window}/withdraw', [InspectionsController::class, 'withdrawWindow'])->defaults('area', 'agency')->where('window', '[a-z0-9]{12}')->name('inspections.windows.withdraw'); // Sprint 47.1
        Route::put('inspections/listings/{listing}/seller-times', [InspectionsController::class, 'sellerTimes'])->defaults('area', 'agency')->where('listing', '[0-9a-z]{26}')->name('inspections.seller-times'); // Sprint 47.1
        Route::put('inspections/seller-times-default', [InspectionsController::class, 'sellerTimesDefault'])->defaults('area', 'agency')->name('inspections.seller-times-default'); // Sprint 47.1
        Route::get('inspections/{inspection}', [InspectionsController::class, 'show'])->defaults('area', 'agency')->whereNumber('inspection')->name('inspections.show');
        Route::patch('inspections/{inspection}', [InspectionsController::class, 'update'])->defaults('area', 'agency')->whereNumber('inspection')->name('inspections.update');
        Route::post('inspections/{inspection}/check-in', [InspectionsController::class, 'checkIn'])->defaults('area', 'agency')->whereNumber('inspection')->middleware('throttle:120,1')->name('inspections.check-in');
        Route::match(['get', 'post'], 'inspections/{inspection}/kiosk', [InspectionsController::class, 'kiosk'])->defaults('area', 'agency')->whereNumber('inspection')->name('inspections.kiosk');
        Route::post('inspections/{inspection}/kiosk/exit', [InspectionsController::class, 'exitKiosk'])->defaults('area', 'agency')->whereNumber('inspection')->middleware('throttle:10,1')->name('inspections.kiosk.exit');
        Route::patch('inspection-attendances/{attendance}', [InspectionsController::class, 'attendance'])->defaults('area', 'agency')->name('inspections.attendance');
        Route::post('inspection-attendances/{attendance}/voice', [InspectionsController::class, 'attendanceVoice'])->defaults('area', 'agency')->whereNumber('attendance')->middleware('throttle:20,1')->name('inspections.attendance.voice'); // Sprint 45.3
        Route::get('inspection-attendances/{attendance}/voice/{job}', [InspectionsController::class, 'attendanceVoiceResult'])->defaults('area', 'agency')->whereNumber('attendance')->where('job', '[A-Za-z0-9_-]{1,120}')->middleware('throttle:60,1')->name('inspections.attendance.voice.result');
        Route::patch('inspection-bookings/{booking}', [InspectionsController::class, 'booking'])->defaults('area', 'agency')->name('inspections.booking');
        Route::post('inspection-requests/{inspectionRequest}/accept', [InspectionsController::class, 'acceptRequest'])->defaults('area', 'agency')->name('inspections.request.accept');
        Route::post('inspection-requests/{inspectionRequest}/decline', [InspectionsController::class, 'declineRequest'])->defaults('area', 'agency')->name('inspections.request.decline');
        Route::get('inbox/{conversation}', [InboxController::class, 'show'])->defaults('area', 'agency')->whereNumber('conversation')->name('inbox.show');
        Route::post('inbox/{conversation}/reply', [InboxController::class, 'reply'])->defaults('area', 'agency')->middleware('throttle:60,1')->name('inbox.reply');
        ReportController::inboxRoutes('agency'); // report a message (Sprint 17.6)
        Route::post('inbox/{conversation}/note', [InboxController::class, 'note'])->defaults('area', 'agency')->middleware('throttle:60,1')->name('inbox.note');
        Route::patch('inbox/{conversation}', [InboxController::class, 'update'])->defaults('area', 'agency')->name('inbox.update');
        Route::post('inbox/{conversation}/take-over', [InboxController::class, 'takeOver'])->defaults('area', 'agency')->name('inbox.take-over');
        Route::get('offers', [OffersController::class, 'index'])->defaults('area', 'agency')->name('offers.index');
        Route::post('offers', [OffersController::class, 'store'])->defaults('area', 'agency')->middleware('throttle:60,1')->name('offers.store');
        Route::put('listings/{listing}/offer-settings', [OffersController::class, 'settings'])->defaults('area', 'agency')->where('listing', '[0-9a-z]{26}')->name('offers.settings');
        Route::get('offers/{listing}', [OfferRoomController::class, 'show'])->defaults('area', 'agency')->where('listing', '[0-9a-z]{26}')->name('offers.room');
        Route::get('offers/{listing}/register.pdf', [OfferRoomController::class, 'register'])->defaults('area', 'agency')->where('listing', '[0-9a-z]{26}')->name('offers.register');
        Route::post('offers/{listing}/round', [OfferRoomController::class, 'round'])->defaults('area', 'agency')->where('listing', '[0-9a-z]{26}')->middleware('throttle:20,1')->name('offers.round');
        Route::put('offers/{listing}/room-settings', [OfferRoomController::class, 'settings'])->defaults('area', 'agency')->where('listing', '[0-9a-z]{26}')->name('offers.room-settings');
        Route::put('offers/{listing}/price', [OfferRoomController::class, 'price'])->defaults('area', 'agency')->where('listing', '[0-9a-z]{26}')->name('offers.price');
        Route::post('offer-responses/{offer}', [OfferRoomController::class, 'respond'])->defaults('area', 'agency')->whereNumber('offer')->middleware('throttle:60,1')->name('offers.respond');
        Route::post('offer-counters/{offer}', [OfferRoomController::class, 'counter'])->defaults('area', 'agency')->whereNumber('offer')->middleware('throttle:60,1')->name('offers.counter');
        Route::post('offer-fell-through/{offer}', [OfferRoomController::class, 'fellThrough'])->defaults('area', 'agency')->whereNumber('offer')->name('offers.fell-through');
        Route::put('offers/{listing}/vendor', [OfferRoomController::class, 'vendor'])->defaults('area', 'agency')->where('listing', '[0-9a-z]{26}')->name('offers.vendor');
        Route::put('assistant', [InboxController::class, 'assistant'])->defaults('area', 'agency')->name('assistant.update');
        Route::post('saved-replies', [InboxController::class, 'storeReply'])->defaults('area', 'agency')->name('saved-replies.store');
        Route::delete('saved-replies/{reply}', [InboxController::class, 'destroyReply'])->defaults('area', 'agency')->name('saved-replies.destroy');
        Route::get('team', [TeamController::class, 'index'])->name('team');
        AgencyStudioController::studioRoutes(AgencyStudioController::class);

        Route::get('help', [AgencyHelpController::class, 'show'])->name('help');
        DealsController::routes('agency');
        NewLeadsController::routes('agency'); // Sprint 50.4
        QuickAddController::routes('agency'); // Sprint 50.7
        ProposalsController::routes('agency');
        AuthoritiesController::routes('agency');
        VendorReportsController::routes('agency');
        Route::get('authorities', [AuthoritiesController::class, 'register'])->name('authorities.register');
        Route::get('listings', ListingsController::class)->defaults('area', 'agency')->name('listings.index');
        NewSaleListingController::routes('agency'); // start a sale listing (Sprint 48.25)
        Route::get('team/routing', [RoutingController::class, 'show'])->name('routing');
        Route::post('team/routing/test', [RoutingController::class, 'test'])->middleware('throttle:60,1')->name('routing.test');
        Route::put('team/routing/agents/{user}', [RoutingController::class, 'agent'])->whereNumber('user')->name('routing.agent');
        Route::put('team/routing/rules', [RoutingController::class, 'rules'])->name('routing.rules');
        Route::put('team/routing/appraisals', [RoutingController::class, 'appraisals'])->name('routing.appraisals'); // Sprint 29.6
        Route::post('availability', [RoutingController::class, 'availability'])->name('availability');
        AgencyHelpJobsController::routes('agency', 'help/jobs');
        Route::middleware('agency.role:principal,admin')->group(function () {
            AgencyMoveController::routes(); // move from MRI or another CRM (Sprint 34.1)
            AgencyMoveImportController::routes(); // bring your data from any system (Sprint 34.2)
            AgencyAgentWebsitesController::routes(); // every agent's website: rules and approvals (Sprint 33.2)
            Route::get('reviews', [ManageReviewsController::class, 'agency'])->name('reviews.index'); // verified reviews (Sprint 17.2)
            AgencyNetworkController::routes(); // agent networks (Sprint 18.1)
            AgencyWebsiteBuilderController::routes(); // storefront pages and menus (Sprint 19.5)
            NetworkEarningsController::routes(); // referrals, revenue share and payouts (Sprint 18.3)
            NetworkProjectsController::routes(); // project stock (Sprint 18.4)
            NetworkAdminController::routes(); // running the network (Sprint 18.6)
            Route::post('reviews/{review}/reply', [ManageReviewsController::class, 'reply'])->whereNumber('review')->middleware('throttle:30,1')->name('reviews.reply');
            Route::post('reviews/{review}/report', [ManageReviewsController::class, 'report'])->whereNumber('review')->middleware('throttle:10,1')->name('reviews.report');
            Route::get('help/reports', [AgencyHelpReportsController::class, 'show'])->name('help.reports');
            Route::get('proposal-template', [ProposalsController::class, 'template'])->name('proposals.template');
            Route::put('proposal-template', [ProposalsController::class, 'saveTemplate'])->name('proposals.template.save');
            Route::get('help/full-service', [AgencyFullServiceController::class, 'index'])->name('help.full-service');
            Route::get('help/full-service/{move}', [AgencyFullServiceController::class, 'index'])->whereNumber('move')->name('help.full-service.show');
            Route::post('help/full-service/{move}/accept', [AgencyFullServiceController::class, 'accept'])->whereNumber('move')->name('help.full-service.accept');
            Route::post('help/full-service/{move}/decline', [AgencyFullServiceController::class, 'decline'])->whereNumber('move')->name('help.full-service.decline');
            Route::post('help/reviews/{review}/reply', [AgencyHelpReportsController::class, 'reply'])->whereNumber('review')->name('help.reviews.reply');
            Route::post('help/reviews/{review}/report', [AgencyHelpReportsController::class, 'report'])->whereNumber('review')->name('help.reviews.report');
            Route::put('help/settings', [AgencyHelpController::class, 'update'])->name('help.settings');
            Route::put('help/services', [AgencyHelpController::class, 'services'])->name('help.services');
            Route::put('help/agents/{profile}', [AgencyHelpController::class, 'agent'])->whereNumber('profile')->name('help.agent');
            Route::post('help/terms', [AgencyHelpController::class, 'terms'])->name('help.terms');
            Route::put('setup/details', [SetupController::class, 'updateDetails'])->name('setup.details');
            OfficeController::routes(); // offices (Sprint 48.23)
            Route::post('setup/move', [SetupController::class, 'moveFrom'])->name('setup.move'); // "Coming from another system?" (Sprint 34.4)
            Route::put('setup/abn', [SetupController::class, 'updateAbn'])->middleware('throttle:10,1')->name('setup.abn'); // Sprint 23.3
            Route::redirect('marketing', '/agency/marketing/brand')->name('marketing');
            Route::get('marketing/brand', [BrandKitController::class, 'show'])->name('marketing.brand');
            Route::post('marketing/brand', [BrandKitController::class, 'update'])->middleware('throttle:30,1')->name('marketing.brand.update');
            Route::post('marketing/brand/photos/{profile}', [BrandKitController::class, 'photo'])->whereNumber('profile')->name('marketing.brand.photo');
            Route::get('marketing/library', [LibraryController::class, 'index'])->name('marketing.library');
            Route::get('marketing/campaigns', [CampaignSettingsController::class, 'index'])->name('marketing.campaigns');
            Route::put('marketing/campaigns/settings/{moment}', [CampaignSettingsController::class, 'update'])->where('moment', '[a-z_]+')->name('marketing.campaigns.settings');
            Route::get('marketing/social', [CampaignSettingsController::class, 'social'])->name('marketing.social');
            Route::post('marketing/social/{platform}/connect', [CampaignSettingsController::class, 'connect'])->where('platform', 'meta|linkedin')->name('marketing.social.connect');
            Route::get('marketing/social/{platform}/callback', [CampaignSettingsController::class, 'callback'])->where('platform', 'meta|linkedin')->name('marketing.social.callback');
            Route::put('marketing/social/{account}', [CampaignSettingsController::class, 'toggle'])->whereNumber('account')->name('marketing.social.toggle');
            Route::delete('marketing/social/{account}', [CampaignSettingsController::class, 'disconnect'])->whereNumber('account')->name('marketing.social.disconnect');
            CampaignController::routes('agency');
            Route::get('marketing/library/return', [LibraryController::class, 'returned'])->name('marketing.library.return');
            Route::post('marketing/library/{template}/add', [LibraryController::class, 'add'])->whereNumber('template')->middleware('throttle:30,1')->name('marketing.library.add');
            Route::post('marketing/library/{template}/buy', [LibraryController::class, 'buy'])->whereNumber('template')->middleware('throttle:checkout')->name('marketing.library.buy');
            Route::post('marketing/library/{template}/rate', [LibraryController::class, 'rate'])->whereNumber('template')->middleware('throttle:30,1')->name('marketing.library.rate');
            Route::get('marketing/templates', [TemplatesController::class, 'index'])->name('marketing.templates');
            Route::post('marketing/templates/choices', [TemplatesController::class, 'choose'])->middleware('throttle:60,1')->name('marketing.templates.choose');
            Route::put('marketing/templates/settings', [TemplatesController::class, 'settings'])->name('marketing.templates.settings');
            Route::post('marketing/templates/{template}/copy', [TemplatesController::class, 'copy'])->whereNumber('template')->middleware('throttle:30,1')->name('marketing.templates.copy');
            Route::get('marketing/templates/{template}', [TemplatesController::class, 'edit'])->whereNumber('template')->name('marketing.templates.edit');
            Route::put('marketing/templates/{template}', [TemplatesController::class, 'update'])->whereNumber('template')->middleware('throttle:60,1')->name('marketing.templates.update');
            Route::delete('marketing/templates/{template}', [TemplatesController::class, 'destroy'])->whereNumber('template')->name('marketing.templates.destroy');
            Route::get('marketing/templates/{template}/preview', [TemplatesController::class, 'preview'])->whereNumber('template')->middleware('throttle:90,1')->name('marketing.templates.preview');
            Route::get('storefront', [StorefrontEditorController::class, 'agencyShow'])->name('storefront.edit');
            Route::post('storefront', [StorefrontEditorController::class, 'agencyUpdate'])->name('storefront.update');
            Route::put('storefront/team', [StorefrontEditorController::class, 'agencyTeam'])->name('storefront.team');
            Route::get('storefront/domain', [DomainController::class, 'show'])->name('storefront.domain');
            Route::post('storefront/domain', [DomainController::class, 'store'])->middleware('throttle:10,1')->name('storefront.domain.store');
            Route::post('storefront/domain/check', [DomainController::class, 'check'])->middleware('throttle:20,1')->name('storefront.domain.check');
            Route::delete('storefront/domain', [DomainController::class, 'destroy'])->name('storefront.domain.destroy');
            Route::post('storefront/email-domain', [DomainController::class, 'emailStore'])->middleware('throttle:10,1')->name('storefront.email-domain.store');
            Route::post('storefront/email-domain/check', [DomainController::class, 'emailCheck'])->middleware('throttle:20,1')->name('storefront.email-domain.check');
            Route::delete('storefront/email-domain', [DomainController::class, 'emailDestroy'])->name('storefront.email-domain.destroy');
            Route::get('portals', [PortalsController::class, 'agencyIndex'])->name('portals.index');
            Route::put('portals/{portal}', [PortalsController::class, 'agencyUpdate'])->name('portals.update');
            Route::put('portals/{portal}/route', [PortalsController::class, 'agencyRoute'])->name('portals.route'); // Sprint 31.1
            Route::get('portal-health', [PortalHealthController::class, 'agency'])->name('portal-health'); // Sprint 31.5
            Route::put('sre/default-package', [PortalsController::class, 'agencySreDefault'])->name('sre.default-package'); // Sprint 31.2
            Route::put('sre/billing', [PortalsController::class, 'agencySreBilling'])->name('sre.billing'); // whose card pays SRE packages (Sprint 48.2)
            SreAgentAccountController::agencyRoutes(); // Sprint 31.3
            Route::post('portals/{portal}/feed', [PortalsController::class, 'agencyFeed'])->name('portals.feed');
            Route::post('portals/{portal}/resend', [PortalsController::class, 'agencyResend'])->middleware('throttle:10,1')->name('portals.resend');
            Route::post('portal-requests', [PortalsController::class, 'agencyRequest'])->middleware('throttle:5,1')->name('portals.request');
            Route::get('socialrealestate/connect', [SreConnectController::class, 'start'])->defaults('area', 'agency')->name('sre.connect');
            Route::get('socialrealestate/callback', [SreConnectController::class, 'callback'])->defaults('area', 'agency')->name('sre.callback');
            Route::get('socialrealestate/join', [SreConnectController::class, 'join'])->defaults('area', 'agency')->name('sre.join');
            Route::delete('socialrealestate', [SreConnectController::class, 'disconnect'])->defaults('area', 'agency')->name('sre.disconnect');
            SreConnectionController::agencyRoutes(); // Sprint 63.2: connect socialrealestate.ai, from here or from SRE
            Route::put('inbox-target', [InboxController::class, 'target'])->name('inbox.target');
            Route::get('contacts', [ContactsController::class, 'index'])->name('contacts.index');
            Route::get('contacts/export', [ContactsController::class, 'export'])->middleware('throttle:5,1')->name('contacts.export');
            Route::get('contacts/{contact}', [ContactsController::class, 'show'])->whereNumber('contact')->name('contacts.show');
            Route::patch('contacts/{contact}', [ContactsController::class, 'update'])->name('contacts.update');
            Route::post('contacts/{contact}/consent', [ContactsController::class, 'consent'])->name('contacts.consent');
            Route::post('contacts/{contact}/merge', [ContactsController::class, 'merge'])->name('contacts.merge');
            Route::post('contacts/{contact}/activities', [ContactsController::class, 'log'])->whereNumber('contact')->name('contacts.log'); // Sprint 33.1
            Route::put('contacts-sharing', [ContactsController::class, 'sharing'])->middleware('agency.role:principal')->name('contacts.sharing'); // Sprint 33.1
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
            // Earnings and splits (Sprint 14.4)
            AiCreditsController::routes(); // Soldly AI credits (Sprint 39.1); replaces the copilot's own page and top-ups
            WebsiteBotController::routes(); // the website bot's settings (Sprint 39.3)
            Route::get('earnings', [EarningsController::class, 'index'])->name('earnings.index');
            Route::get('earnings/export', [EarningsController::class, 'export'])->middleware('throttle:10,1')->name('earnings.export');
            Route::put('earnings/{user}/split', [EarningsController::class, 'split'])->whereNumber('user')->name('earnings.split');
            // Your CRM (Sprint 14.1)
            Route::get('crm', [CrmController::class, 'index'])->middleware('plan.feature:crm')->name('crm.index');
            Route::post('crm', [CrmController::class, 'connect'])->middleware('throttle:10,1')->middleware('plan.feature:crm')->name('crm.connect');
            Route::put('crm/{connection}/staff', [CrmController::class, 'staff'])->whereNumber('connection')->middleware('plan.feature:crm')->name('crm.staff');
            Route::put('crm/{connection}/directions', [CrmController::class, 'directions'])->whereNumber('connection')->middleware('plan.feature:crm')->name('crm.directions');
            Route::post('crm/{connection}/preview', [CrmController::class, 'preview'])->whereNumber('connection')->middleware('throttle:5,1')->middleware('plan.feature:crm')->name('crm.preview');
            Route::post('crm/{connection}/start', [CrmController::class, 'start'])->whereNumber('connection')->middleware('throttle:5,1')->middleware('plan.feature:crm')->name('crm.start');
            Route::post('crm/{connection}/undo', [CrmController::class, 'undo'])->whereNumber('connection')->middleware('throttle:10,1')->middleware('plan.feature:crm')->name('crm.undo');
            Route::post('crm/{connection}/pause', [CrmController::class, 'pause'])->whereNumber('connection')->middleware('plan.feature:crm')->name('crm.pause');
            Route::post('crm/{connection}/recheck', [CrmController::class, 'recheck'])->whereNumber('connection')->middleware('throttle:5,1')->middleware('plan.feature:crm')->name('crm.recheck');
            Route::delete('crm/{connection}', [CrmController::class, 'destroy'])->whereNumber('connection')->middleware('plan.feature:crm')->name('crm.destroy');
            Route::post('crm/changes/{change}/retry', [CrmController::class, 'retry'])->whereNumber('change')->middleware('throttle:30,1')->middleware('plan.feature:crm')->name('crm.retry');
            Route::post('crm/conflicts/{conflict}/swap', [CrmController::class, 'swap'])->whereNumber('conflict')->middleware('plan.feature:crm')->name('crm.swap');
            Route::post('crm/reviews/{review}', [CrmController::class, 'review'])->whereNumber('review')->middleware('plan.feature:crm')->name('crm.review');
            Route::get('api', [ApiPartnersController::class, 'index'])->middleware('plan.feature:api')->name('api.index');
            Route::get('feeds', [ScheduledFeedsController::class, 'index'])->name('feeds.index');
            Route::get('website', [WebsiteController::class, 'index'])->name('website.index');
            Route::post('website/keys', [WebsiteController::class, 'store'])->middleware('throttle:10,1')->name('website.keys.store');
            Route::put('website/keys/{key}', [WebsiteController::class, 'update'])->whereNumber('key')->name('website.keys.update');
            Route::delete('website/keys/{key}', [WebsiteController::class, 'destroy'])->whereNumber('key')->name('website.keys.destroy');
            Route::put('website/main-site', [WebsiteController::class, 'mainSite'])->name('website.main-site');
            Route::post('website/wordpress-key', [WebsiteController::class, 'wordpressKey'])->middleware('throttle:5,1')->name('website.wordpress-key');
            Route::get('website/wordpress-plugin.zip', [WebsiteController::class, 'plugin'])->middleware('throttle:10,1')->name('website.plugin');
            WebsiteRequestsController::routes(); // paid website change requests and add-ons (Sprint 30.4)
            Route::post('feeds', [ScheduledFeedsController::class, 'store'])->middleware('throttle:20,1')->name('feeds.store');
            Route::put('feeds/{feed}', [ScheduledFeedsController::class, 'update'])->whereNumber('feed')->name('feeds.update');
            Route::post('feeds/{feed}/run', [ScheduledFeedsController::class, 'run'])->whereNumber('feed')->middleware('throttle:10,1')->name('feeds.run');
            Route::post('feeds/{feed}/pause', [ScheduledFeedsController::class, 'pause'])->whereNumber('feed')->name('feeds.pause');
            Route::post('feeds/{feed}/token', [ScheduledFeedsController::class, 'token'])->whereNumber('feed')->middleware('throttle:10,1')->name('feeds.token');
            Route::delete('feeds/{feed}', [ScheduledFeedsController::class, 'destroy'])->whereNumber('feed')->name('feeds.destroy');
            Route::post('api', [ApiPartnersController::class, 'store'])->middleware('throttle:10,1')->middleware('plan.feature:api')->name('api.store');
            Route::post('api/{client}/secret', [ApiPartnersController::class, 'rotate'])->middleware('throttle:10,1')->middleware('plan.feature:api')->name('api.rotate');
            Route::post('api/{client}/toggle', [ApiPartnersController::class, 'toggle'])->middleware('plan.feature:api')->name('api.toggle');
            Route::delete('api/{client}', [ApiPartnersController::class, 'destroy'])->middleware('plan.feature:api')->name('api.destroy');
            Route::post('api/{client}/webhooks', [ApiPartnersController::class, 'storeWebhook'])->middleware('throttle:10,1')->middleware('plan.feature:api')->name('api.webhooks.store');
            Route::post('webhooks/{endpoint}/toggle', [ApiPartnersController::class, 'toggleWebhook'])->middleware('plan.feature:api')->name('api.webhooks.toggle');
            Route::post('webhooks/{endpoint}/test', [ApiPartnersController::class, 'pingWebhook'])->middleware('throttle:10,1')->middleware('plan.feature:api')->name('api.webhooks.test');
            Route::delete('webhooks/{endpoint}', [ApiPartnersController::class, 'destroyWebhook'])->middleware('plan.feature:api')->name('api.webhooks.destroy');
            Route::post('webhook-deliveries/{delivery}/replay', [ApiPartnersController::class, 'replay'])->middleware('throttle:30,1')->middleware('plan.feature:api')->name('api.webhooks.replay');
            Route::post('setup/brand', [SetupController::class, 'updateBrand'])->name('setup.brand');
            Route::post('team/invitations', [TeamController::class, 'invite'])->middleware('throttle:public-forms')->name('team.invite');
            Route::put('team/members/{membership}/plan', [TeamController::class, 'setPlan'])->whereNumber('membership')->name('team.plan'); // Sprint 51.5
            Route::put('team/agents-pay', [TeamController::class, 'setAgentsPay'])->name('team.agents-pay'); // Sprint 53.6
            Route::delete('team/invitations/{invitation}', [TeamController::class, 'revoke'])->name('team.revoke');

            Route::get('packages', [PackageController::class, 'index'])->name('packages.index');
            Route::post('packages', [PackageController::class, 'store'])->name('packages.store');
            Route::post('packages/templates', [PackageController::class, 'copyTemplates'])->name('packages.templates');
            Route::put('packages/refund-policy', [PackageController::class, 'refundPolicy'])->name('packages.refund-policy');
            Route::put('packages/private-selling', [PackageController::class, 'privateSelling'])->name('packages.private-selling'); // Sprint 30.2
            // Sprint 15C.5: easier to run: a live preview, ready-made starters, duplicate, order.
            Route::post('packages/preview', [PackageController::class, 'preview'])->middleware('throttle:120,1')->name('packages.preview');
            Route::post('packages/starters', [PackageController::class, 'starter'])->name('packages.starters');
            Route::put('packages/order', [PackageController::class, 'order'])->name('packages.order');
            Route::post('packages/{package}/duplicate', [PackageController::class, 'duplicate'])->whereNumber('package')->name('packages.duplicate');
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
            Route::post('success-fees/{order}/waive', [PaymentsController::class, 'waiveFee'])->name('success-fees.waive'); // Sprint 15C.4
            PayLaterController::routes('agency'); // pay at settlement (Sprint 48.3)
        });

        Route::middleware('agency.role:principal')->prefix('billing')->name('billing.')->group(function () {
            Route::get('/', [BillingController::class, 'show'])->name('show');
            Route::post('checkout', [BillingController::class, 'checkout'])->name('checkout');
            Route::post('portal', [BillingController::class, 'portal'])->name('portal');
            Route::put('plan', [BillingController::class, 'changePlan'])->name('plan');
            Route::put('sre-feed', [BillingController::class, 'sreFeed'])->name('sre-feed'); // Sprint 30.1
            Route::post('cancel', [BillingController::class, 'cancel'])->name('cancel');
            Route::post('resume', [BillingController::class, 'resume'])->name('resume');
        });
    });
});

// A private landlord starts a rental listing (Sprint 17.3): any signed-in person, even before they have a listing.
Route::middleware(['auth', 'verified']) // Sprint 48.11: also on agencies' storefronts (the seller home links here)
    ->prefix('seller')->name('seller.')->group(fn () => NewRentalController::routes('seller'));

// Listing reels for their owners (Sprint 16.4): short-lived signed links to watch or download.
Route::get('reels/{reel}.{ext}', [ListingReelController::class, 'file'])->whereNumber('reel')->where('ext', 'mp4|jpg')->middleware('signed')->name('listing-reels.file');

// SoldSolo homes in ChatGPT, Claude and other AI assistants (Sprint 16.3): the public MCP server.
Route::middleware('throttle:120,1')->group(function () {
    Route::post('mcp', [McpController::class, 'post'])->name('mcp');
    Route::get('mcp', [McpController::class, 'get'])->name('mcp.get');
    Route::delete('mcp', [McpController::class, 'delete'])->name('mcp.delete');
});

// Recommend MCS links and booking webhooks (Sprint 35.3).
Route::middleware('site:platform')->group(fn () => McsController::publicRoutes());

// /ideas and /whats-new from emails go to the person's own area (Sprint 35.1).
Route::middleware(['site:platform', 'auth'])->group(fn () => IdeasController::shortcuts());

// Soldly support leaving an agency's back office (Sprint 34.5).
Route::middleware(['site:platform', 'auth', 'platform'])->post('support/leave', [AssistedMovesController::class, 'leave'])->name('support.leave');

Route::middleware(['site:platform', 'auth', 'verified', 'platform'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', AdminDashboardController::class)->name('dashboard');
    Route::get('search', HqSearchController::class)->middleware('throttle:60,1')->name('search'); // Sprint 59.1
    WorkQueueController::routes(); // Sprint 59.2
    SecurityLogController::routes(); // Sprint 62.2
    PrivateSellingController::routes(); // Sprint 69.5: HQ's private selling desk
    // Website builder (Sprint 19.4): SoldSolo's own site and storefront. Super admins only.
    Route::middleware('platform:super_admin')->prefix('website')->name('website.')->group(function () {
        Route::get('/', [WebsiteBuilderController::class, 'index'])->name('index');
        Route::post('pages', [WebsiteBuilderController::class, 'store'])->name('pages.store');
        Route::get('pages/{page}', [WebsiteBuilderController::class, 'edit'])->whereNumber('page')->name('pages.edit');
        Route::put('pages/{page}', [WebsiteBuilderController::class, 'update'])->whereNumber('page')->name('pages.update');
        Route::post('pages/{page}/publish', [WebsiteBuilderController::class, 'publish'])->whereNumber('page')->name('pages.publish');
        Route::post('pages/{page}/discard', [WebsiteBuilderController::class, 'discard'])->whereNumber('page')->name('pages.discard');
        Route::post('pages/{page}/unpublish', [WebsiteBuilderController::class, 'unpublish'])->whereNumber('page')->name('pages.unpublish');
        Route::post('pages/{page}/versions/{version}/restore', [WebsiteBuilderController::class, 'restore'])->whereNumber(['page', 'version'])->name('pages.restore');
        Route::delete('pages/{page}', [WebsiteBuilderController::class, 'destroy'])->whereNumber('page')->name('pages.destroy');
        Route::get('pages/{page}/preview', [WebsiteBuilderController::class, 'preview'])->whereNumber('page')->name('pages.preview');
        Route::post('pages/{page}/ai/draft', [WebsiteBuilderController::class, 'aiDraft'])->whereNumber('page')->middleware('throttle:10,1')->name('pages.ai.draft'); // Sprint 30.6
        Route::post('pages/{page}/ai/rewrite', [WebsiteBuilderController::class, 'aiRewrite'])->whereNumber('page')->middleware('throttle:30,1')->name('pages.ai.rewrite');
        Route::post('pages/{page}/review', [WebsiteBuilderController::class, 'review'])->whereNumber('page')->middleware('throttle:30,1')->name('pages.review');
        Route::get('templates/{template}/preview', [WebsiteBuilderController::class, 'previewTemplate'])->name('templates.preview');
        Route::post('templates/{template}/apply', [WebsiteBuilderController::class, 'applyTemplate'])->middleware('throttle:10,1')->name('templates.apply'); // Sprint 30.7
        Route::post('templates', [WebsiteBuilderController::class, 'saveTemplate'])->name('templates.store');
        Route::post('templates/{template}/toggle', [WebsiteBuilderController::class, 'toggleTemplate'])->name('templates.toggle');
        Route::post('settings', [WebsiteBuilderController::class, 'settings'])->name('settings');
        Route::post('images', [WebsiteBuilderController::class, 'image'])->middleware('throttle:60,1')->name('images');
    });
    // Integrations (Sprint 28.1): staff see the status; super admins change and test, after confirming their password.
    Route::get('integrations', [AdminIntegrationsController::class, 'index'])->name('integrations.index');
    Route::get('integrations/{integration}', [AdminIntegrationsController::class, 'show'])->where('integration', '[a-z_]+')->middleware('password.confirm')->name('integrations.show');
    Route::middleware(['platform:super_admin', 'password.confirm'])->group(function () {
        Route::put('integrations/{integration}', [AdminIntegrationsController::class, 'update'])->where('integration', '[a-z_]+')->middleware('throttle:30,1')->name('integrations.update');
        Route::post('integrations/{integration}/test', [AdminIntegrationsController::class, 'test'])->where('integration', '[a-z_]+')->middleware('throttle:10,1')->name('integrations.test');
    });
    // Every Australian suburb (Sprint 29.9): staff see the list; super admins refresh it.
    Route::get('suburbs', [AdminSuburbsController::class, 'index'])->name('suburbs.index');
    Route::post('suburbs/refresh', [AdminSuburbsController::class, 'refresh'])->middleware(['platform:super_admin', 'throttle:5,60'])->name('suburbs.refresh');
    Route::get('ai-assistants', [AdminAiAssistantsController::class, 'index'])->name('ai-assistants.index');
    Route::put('ai-assistants', [AdminAiAssistantsController::class, 'update'])->name('ai-assistants.update');
    Route::get('design-system', fn () => Inertia::render('admin/design-system'))->name('design-system');
    Route::get('templates', [TemplateReviewController::class, 'index'])->name('templates.index');
    Route::get('developers', [AdminDevelopersController::class, 'index'])->name('developers.index');
    Route::post('developer-apps/{app}/review', [AdminDevelopersController::class, 'review'])->whereNumber('app')->name('developer-apps.review');
    Route::post('developer-apps/{app}/suspend', [AdminDevelopersController::class, 'suspend'])->whereNumber('app')->name('developer-apps.suspend');
    Route::get('letterbox-partners', [LetterboxPartnersController::class, 'index'])->name('letterbox-partners.index');
    Route::post('letterbox-partners', [LetterboxPartnersController::class, 'store'])->name('letterbox-partners.store');
    Route::put('letterbox-partners/{partner}', [LetterboxPartnersController::class, 'update'])->whereNumber('partner')->name('letterbox-partners.update');
    Route::get('reel-music', [ReelMusicController::class, 'index'])->name('reel-music.index'); // Sprint 46.2
    Route::post('reel-music', [ReelMusicController::class, 'store'])->middleware('throttle:20,60')->name('reel-music.store');
    Route::put('reel-music/{track}', [ReelMusicController::class, 'update'])->whereNumber('track')->name('reel-music.update');
    Route::get('templates/{template}/preview', [TemplateReviewController::class, 'preview'])->whereNumber('template')->middleware('throttle:120,1')->name('templates.preview');
    Route::post('templates/{template}/review', [TemplateReviewController::class, 'review'])->whereNumber('template')->name('templates.review');
    Route::post('designers/{designer}', [TemplateReviewController::class, 'designer'])->whereNumber('designer')->name('designers.decide');
    Route::post('template-purchases/{purchase}/refund', [TemplateReviewController::class, 'refund'])->whereNumber('purchase')->middleware('throttle:10,1')->name('template-purchases.refund');
    Route::get('trust', [AdminTrustController::class, 'index'])->name('trust.index');
    Route::post('trust/briefs/{brief}/licence', [AdminTrustController::class, 'verifyLicence'])->whereNumber('brief')->name('trust.licence');
    Route::post('trust/briefs/{brief}', [AdminTrustController::class, 'brief'])->whereNumber('brief')->name('trust.brief');
    Route::post('trust/replies/{reply}', [AdminTrustController::class, 'reply'])->whereNumber('reply')->name('trust.reply');
    Route::post('trust/help/{task}', [AdminTrustController::class, 'resolveHelp'])->whereNumber('task')->name('trust.help');
    Route::post('trust/reports/{report}', [AdminTrustController::class, 'decide'])->whereNumber('report')->name('trust.reports.decide'); // Sprint 17.6
    Route::post('trust/duplicates/{report}/dismiss', [AdminTrustController::class, 'dismissDuplicate'])->whereNumber('report')->name('trust.duplicates.dismiss'); // Sprint 17.5
    Route::post('trust/reviews/{review}', [ManageReviewsController::class, 'moderate'])->whereNumber('review')->name('trust.review'); // Sprint 17.2
    Route::post('trust/reviews/{review}/reply', [ManageReviewsController::class, 'soldlyReply'])->whereNumber('review')->name('trust.review.reply');
    Route::get('marketplace', [AdminMarketplaceController::class, 'index'])->name('marketplace.index');
    Route::post('marketplace/statements', [AdminMarketplaceController::class, 'statements'])->name('marketplace.statements');
    Route::post('marketplace/statements/{statement}/paid', [AdminMarketplaceController::class, 'paid'])->whereNumber('statement')->name('marketplace.paid');
    Route::post('marketplace/reviews/{review}', [AdminMarketplaceController::class, 'review'])->whereNumber('review')->name('marketplace.review');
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
    AdminWebsiteRequestsController::routes(); // Sprint 30.4
    Route::put('pricing/plans/{plan}', [PricingController::class, 'updatePlan'])->name('pricing.plans.update');
    Route::put('pricing/packages/{package}', [PricingController::class, 'updatePackage'])->name('pricing.packages.update');
    Route::put('pricing/savings', [PricingController::class, 'updateSavings'])->name('pricing.savings.update');
    Route::put('pricing/founding', [PricingController::class, 'updateFounding'])->name('pricing.founding.update'); // Sprint 52.2
    Route::put('pricing/live-demo', [PricingController::class, 'updateLiveDemo'])->name('pricing.live-demo.update'); // Sprint 52.4
    Route::put('pricing/gst', [PricingController::class, 'updateGst'])->name('pricing.gst.update'); // Sprint 38.4
    Route::put('pricing/ai-credits', [PricingController::class, 'updateAiCredits'])->name('pricing.ai-credits.update'); // Sprint 39.1
    Route::post('pricing/gst/move', [PricingController::class, 'moveToGst'])->middleware('throttle:5,1')->name('pricing.gst.move'); // Sprint 38.4
    Route::put('pricing/portal-launches', [PricingController::class, 'updatePortalLaunches'])->name('pricing.portal-launches.update'); // Sprint 31.1
    Route::put('pricing/lead-fee', [PricingController::class, 'updateLeadFee'])->name('pricing.lead-fee.update'); // Sprint 70.1
    Route::put('pricing/sre-packages', [PricingController::class, 'updateSrePackages'])->name('pricing.sre-packages.update'); // Sprint 31.2
    Route::put('pricing/socialrealestate', [PricingController::class, 'updateSre'])->name('pricing.sre.update');
    Route::put('pricing/messaging', [PricingController::class, 'updateMessaging'])->name('pricing.messaging.update');
    Route::put('pricing/id-checks', [PricingController::class, 'updateIdChecks'])->name('pricing.id-checks.update');
    Route::put('pricing/esign', [PricingController::class, 'updateEsign'])->name('pricing.esign.update');
    Route::put('pricing/proceeds', [PricingController::class, 'updateProceeds'])->name('pricing.proceeds.update');
    Route::put('pricing/contracts', [PricingController::class, 'updateContracts'])->name('pricing.contracts.update'); // Sprint 17.1
    Route::post('contracts/{contract}/resend', [PricingController::class, 'resendContract'])->whereNumber('contract')->middleware('throttle:10,1')->name('contracts.resend');
    Route::get('enquiries', [AdminEnquiryController::class, 'index'])->name('enquiries.index');
    AdminPartnersController::routes(); // the referral programme (Sprint 40.3)
    AdminAcademyController::routes(); // the Academy's common courses (Sprint 41.1)
    Route::post('ask', HqAskController::class)->middleware(['platform:super_admin', 'throttle:30,1'])->name('ask'); // Ask for HQ
    Route::put('enquiries/demo-calendar', [AdminEnquiryController::class, 'demoCalendar'])->name('enquiries.demo-calendar'); // Sprint 39.2
    Route::get('privacy', [AdminPrivacyRequestController::class, 'index'])->name('privacy.index');
    Route::post('privacy/export', [AdminPrivacyRequestController::class, 'export'])->middleware('throttle:10,1')->name('privacy.export');
    Route::delete('privacy', [AdminPrivacyRequestController::class, 'destroy'])->middleware('throttle:10,1')->name('privacy.destroy');
    Route::get('agencies', [AdminAgencyController::class, 'index'])->name('agencies.index');
    // Assisted moves (Sprint 34.5).
    Route::post('moves/{grant}/assign', [AssistedMovesController::class, 'assign'])->whereNumber('grant')->name('moves.assign');
    Route::post('moves/{grant}/enter', [AssistedMovesController::class, 'enter'])->whereNumber('grant')->name('moves.enter');
    Route::post('moves/{grant}/more-time', [AssistedMovesController::class, 'moreTime'])->whereNumber('grant')->name('moves.more-time');
    Route::post('agencies/{agency}/licence', [AdminAgencyController::class, 'verifyLicence'])->name('agencies.licence.verify');
    AdminIdeasController::routes(); // Sprint 35.1
    AdminRewardsController::routes(); // Sprint 35.2
    AdminMcsController::routes(); // Sprint 35.3
    McsResultsController::routes(); // Sprint 35.5
    PartnerStatementsController::routes(); // Sprint 35.8
    Route::post('agencies/{agency}/trial', [AdminAgencyController::class, 'extendTrial'])->name('agencies.trial.extend'); // Sprint 34.4
    Route::delete('agencies/{agency}/licence', [AdminAgencyController::class, 'unverifyLicence'])->name('agencies.licence.unverify');
    Route::get('listings', [AdminListingsController::class, 'index'])->name('listings.index'); // Sprint 21.1
    Route::get('portal-health', [PortalHealthController::class, 'admin'])->name('portal-health'); // Sprint 31.5
    SreStatementController::routes(); // Sprint 32.1
    SrePaymentsController::routes(); // Sprint 48.1
    RevenueController::routes(); // Sprint 15A.2
    Route::get('cells', CellsController::class)->middleware('platform:super_admin')->name('cells'); // Sprint 49.5
    PhoneAppsController::routes(); // Sprint 15B.4
    Route::middleware('platform:super_admin')->group(fn () => PayLaterController::routes('admin')); // Sprint 48.3
    PortalLinksController::routes(); // Sprint 32.2
    AdminMovesController::routes(); // Sprint 34.1
    AdminAdsController::routes(); // ads, spend and margin (Sprint 33.8)
    AdminAgentToolsController::routes(); // tool defaults, prices, health, switch-offs, usage (Sprint 33.9)
    Route::get('listings/{listing}/edit', [AdminStudioController::class, 'edit'])->name('listings.edit');
    Route::post('listings/{listing}/media', [AdminStudioController::class, 'mediaStore'])->middleware('throttle:studio')->name('listings.media.store');
    Route::post('listings/{listing}/media/links', [AdminStudioController::class, 'mediaLink'])->middleware('throttle:studio')->name('listings.media.link');
    Route::put('listings/{listing}/media/order', [AdminStudioController::class, 'mediaOrder'])->middleware('throttle:studio')->name('listings.media.order');
    Route::get('listings/{listing}/media', [AdminStudioController::class, 'mediaIndex'])->name('listings.media.index');
    Route::post('listings/{listing}/media/recommended-order', [AdminStudioController::class, 'mediaRecommendedOrder'])->middleware('throttle:studio')->name('listings.media.recommended');
    Route::patch('listings/{listing}/media/{media}', [AdminStudioController::class, 'mediaUpdate'])->middleware('throttle:studio')->name('listings.media.update');
    Route::delete('listings/{listing}/media/{media}', [AdminStudioController::class, 'mediaDestroy'])->middleware('throttle:studio')->name('listings.media.destroy');
    Route::post('listings/{listing}/media/{media}/enhance', [AdminStudioController::class, 'mediaEnhance'])->middleware('throttle:studio')->name('listings.media.enhance'); // Sprint 44.1
    Route::post('listings/{listing}/media/{media}/original', [AdminStudioController::class, 'mediaOriginal'])->middleware('throttle:studio')->name('listings.media.original');
    Route::post('listings/{listing}/ai/photos', [AdminStudioController::class, 'aiPhotos'])->middleware('throttle:checkout')->name('listings.ai.photos');
    Route::post('listings/{listing}/ai/suggestions/{suggestion}', [AdminStudioController::class, 'aiAnswer'])->middleware('throttle:studio')->name('listings.ai.answer');
    Route::post('listings/{listing}/ai/write', [AdminStudioController::class, 'aiWrite'])->middleware('throttle:checkout')->name('listings.ai.write');
    Route::post('listings/{listing}/ai/draft', [AdminStudioController::class, 'aiDraft'])->middleware('throttle:checkout')->name('listings.ai.draft'); // Sprint 74
    Route::post('listings/{listing}/ai/draft/check', [AdminStudioController::class, 'aiDraftCheck'])->middleware('throttle:studio')->name('listings.ai.draft.check');
    Route::post('listings/{listing}/ai/draft/change', [AdminStudioController::class, 'aiDraftChange'])->middleware('throttle:checkout')->name('listings.ai.draft.change');
    Route::get('listings/{listing}/preview', [AdminStudioController::class, 'preview'])->name('listings.preview'); // Sprint 44.3
    Route::get('listings/{listing}/preview/photos', [AdminStudioController::class, 'previewPhotos'])->name('listings.preview.photos'); // Sprint 71.9
    Route::post('listings/{listing}/preview-link', [AdminStudioController::class, 'previewLink'])->middleware('throttle:20,60')->name('listings.preview-link');
    Route::post('listings/{listing}/ai/voice', [AdminStudioController::class, 'aiVoice'])->middleware('throttle:10,1')->name('listings.ai.voice'); // Sprint 44.2
    Route::get('listings/{listing}/ai/voice/{job}', [AdminStudioController::class, 'aiVoiceResult'])->where('job', '[A-Za-z0-9_-]{1,120}')->middleware('throttle:60,1')->name('listings.ai.voice.result');
    Route::patch('listings/{listing}', [AdminStudioController::class, 'update'])->middleware('throttle:studio')->name('listings.update');
    Route::post('listings/{listing}/status', [AdminStudioController::class, 'changeStatus'])->middleware('throttle:studio')->name('listings.status');
    Route::get('listings/{listing}/marketing', [AdminStudioController::class, 'marketing'])->name('listings.marketing');
    Route::post('listings/{listing}/marketing', [AdminStudioController::class, 'marketingGenerate'])->middleware('throttle:checkout')->name('listings.marketing.generate');
    Route::post('listings/{listing}/marketing/captions', [AdminStudioController::class, 'marketingCaptions'])->middleware('throttle:10,60')->name('listings.marketing.captions'); // Sprint 46.1
    Route::post('listings/{listing}/marketing/reel', [AdminStudioController::class, 'marketingReel'])->middleware('throttle:10,60')->name('listings.marketing.reel'); // Sprint 16.4
    Route::put('listings/{listing}/marketing/reel', [AdminStudioController::class, 'marketingReelSettings'])->middleware('throttle:20,60')->name('listings.marketing.reel.settings'); // Sprint 46.2
    Route::get('billing', [AdminBillingController::class, 'index'])->name('billing.index');
    Route::post('billing/orders/{order}/refund', [AdminBillingController::class, 'refund'])->name('billing.refund');
    Route::get('approvals', [AdminApprovalController::class, 'index'])->name('approvals.index');
    Route::post('approvals/{review}/approve', [AdminApprovalController::class, 'approve'])->name('approvals.approve');
    Route::post('approvals/{review}/send-back', [AdminApprovalController::class, 'sendBack'])->name('approvals.send-back');
    Route::get('promo-codes', [AdminPromoCodeController::class, 'index'])->name('promo-codes.index');
    Route::post('promo-codes', [AdminPromoCodeController::class, 'store'])->name('promo-codes.store');
    Route::patch('promo-codes/{code}', [AdminPromoCodeController::class, 'update'])->name('promo-codes.update');
    Route::patch('enquiries/{enquiry}', [AdminEnquiryController::class, 'update'])->name('enquiries.update');
    Route::get('conveyancers', [AdminConveyancerDirectoryController::class, 'index'])->name('conveyancers.index');
    Route::post('conveyancers', [AdminConveyancerDirectoryController::class, 'store'])->name('conveyancers.store');
    Route::patch('conveyancers/{conveyancer}', [AdminConveyancerDirectoryController::class, 'toggle'])->whereNumber('conveyancer')->name('conveyancers.toggle');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// Pages made with the website builder (Sprint 19.4), only where nothing else has the address.
Route::fallback(SitePageController::class)->name('site.page');
