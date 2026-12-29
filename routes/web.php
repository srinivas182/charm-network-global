<?php

use App\Domain\Members\UsernamePolicy;
use App\Http\Controllers\Admin\AcademyController as AdminAcademyController;
use App\Http\Controllers\Admin\ApiController as AdminApiController;
use App\Http\Controllers\Admin\AssistantController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BooksOrdersController;
use App\Http\Controllers\Admin\CommsController;
use App\Http\Controllers\Admin\ComplianceController;
use App\Http\Controllers\Admin\CompPlanController;
use App\Http\Controllers\Admin\GenealogyController;
use App\Http\Controllers\Admin\HelpController as AdminHelpController;
use App\Http\Controllers\Admin\IncomeDisclosureController;
use App\Http\Controllers\Admin\IntegrationsController;
use App\Http\Controllers\Admin\LedgerController;
use App\Http\Controllers\Admin\MarketsController;
use App\Http\Controllers\Admin\Member360Controller;
use App\Http\Controllers\Admin\MembersController;
use App\Http\Controllers\Admin\OverridesController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\PayoutsController;
use App\Http\Controllers\Admin\PlanSimulatorController;
use App\Http\Controllers\Admin\PrivacyController;
use App\Http\Controllers\Admin\RecognitionController;
use App\Http\Controllers\Admin\RefundsController;
use App\Http\Controllers\Admin\RiskController;
use App\Http\Controllers\Admin\ShopifyOrdersController;
use App\Http\Controllers\Admin\SiteReviewController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\SupportTicketsController;
use App\Http\Controllers\Admin\TaxController;
use App\Http\Controllers\Admin\WebsiteController as AdminWebsiteController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\DevelopersController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\IncomeDisclosurePageController;
use App\Http\Controllers\Join\JoinController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Member\AcademyController as MemberAcademyController;
use App\Http\Controllers\Member\AlertsController;
use App\Http\Controllers\Member\AnnualFeeController;
use App\Http\Controllers\Member\BooksController;
use App\Http\Controllers\Member\CelebrationsController;
use App\Http\Controllers\Member\CommissionsController;
use App\Http\Controllers\Member\ComplianceController as MemberComplianceController;
use App\Http\Controllers\Member\DashboardController;
use App\Http\Controllers\Member\EventsController;
use App\Http\Controllers\Member\HelpController;
use App\Http\Controllers\Member\MessagesController;
use App\Http\Controllers\Member\OrdersController;
use App\Http\Controllers\Member\PaymentureWalletController;
use App\Http\Controllers\Member\PayoutAccountController;
use App\Http\Controllers\Member\PushSubscriptionController;
use App\Http\Controllers\Member\RetailLogController;
use App\Http\Controllers\Member\SecurityController;
use App\Http\Controllers\Member\ShareController;
use App\Http\Controllers\Member\ShopController;
use App\Http\Controllers\Member\StatementController;
use App\Http\Controllers\Member\SupportController;
use App\Http\Controllers\Member\TeamController;
use App\Http\Controllers\Member\TeamFollowUpController;
use App\Http\Controllers\Member\WalletController;
use App\Http\Controllers\Member\WebsiteController;
use App\Http\Controllers\PrintFileController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\StepUpController;
use App\Http\Controllers\Webhooks\LuluWebhookController;
use App\Http\Controllers\Webhooks\MailchimpWebhookController;
use App\Http\Controllers\Webhooks\NmiWebhookController;
use App\Http\Controllers\Webhooks\PayoutWebhookController;
use App\Http\Controllers\Webhooks\ShopifyWebhookController;
use App\Http\Controllers\Webhooks\StripeWebhookController;
use App\Http\Controllers\Webhooks\TwilioSmsWebhookController;
use Illuminate\Support\Facades\Route;

// D0 · Public landing page (sponsor from a remembered link, otherwise root 3333).
Route::get('/', [LandingController::class, 'home'])->name('home');
// Corporate website (Sprint 23d): blog, RSS and sitemap. Website pages themselves resolve in LandingController.
Route::get('blog', [BlogController::class, 'index'])->name('blog');
Route::get('blog/feed', [BlogController::class, 'feed'])->middleware('throttle:60,1')->name('blog.feed');
Route::get('blog/{slug}', [BlogController::class, 'show'])->where('slug', '[a-z0-9-]{2,60}')->name('blog.post');
Route::get('sitemap.xml', [BlogController::class, 'sitemap'])->middleware('throttle:30,1')->name('sitemap');

// Load balancer and uptime monitoring.
Route::get('health', HealthController::class)->name('health');

// Income Disclosure Statement (public): the current one, earlier versions, and a PDF.
Route::get('income-disclosure', [IncomeDisclosurePageController::class, 'show'])->name('income-disclosure');
Route::get('developers', DevelopersController::class)->name('developers');
Route::get('income-disclosure/{version}', [IncomeDisclosurePageController::class, 'show'])->where('version', 'IDS-[A-Za-z0-9-]+')->name('income-disclosure.version');
Route::get('income-disclosure/{version}/pdf', [IncomeDisclosurePageController::class, 'pdf'])->where('version', 'IDS-[A-Za-z0-9-]+')->middleware('throttle:30,1')->name('income-disclosure.pdf');

// Academy certificate check (public).
Route::get('certificates/{code}', CertificateController::class)->where('code', '[A-Za-z0-9]{10}')->middleware('throttle:60,1')->name('certificate');

// Member websites: photos and the "Ask me a question" form (Sprint 16).
Route::get('site-photo/{member}/{file}', [SiteController::class, 'photo'])->whereNumber('member')->where('file', '[A-Za-z0-9]{24}\.jpg')->name('site.photo');
Route::post('site/{member}/ask', [SiteController::class, 'ask'])->whereNumber('member')->middleware('throttle:5,1')->name('site.ask');

// Provider webhooks: signature-checked, processed exactly once, no session or CSRF.
Route::post('webhooks/shopify', ShopifyWebhookController::class)->middleware('throttle:600,1')->name('webhooks.shopify');
Route::post('webhooks/lulu', LuluWebhookController::class)->middleware('throttle:600,1')->name('webhooks.lulu');
Route::post('webhooks/stripe', StripeWebhookController::class)->middleware('throttle:600,1')->name('webhooks.stripe');
Route::post('webhooks/nmi', NmiWebhookController::class)->middleware('throttle:600,1')->name('webhooks.nmi');
Route::post('webhooks/twilio/sms', TwilioSmsWebhookController::class)->middleware('throttle:600,1')->name('webhooks.twilio-sms');
Route::match(['get', 'post'], 'webhooks/mailchimp/{token}', MailchimpWebhookController::class)->where('token', '[a-f0-9]{40}')->middleware('throttle:600,1')->name('webhooks.mailchimp');
Route::post('webhooks/payouts/{provider}', PayoutWebhookController::class)->whereIn('provider', ['paymenture', 'payquicker'])->middleware('throttle:600,1')->name('webhooks.payouts');

// Sprint 25c · Honesty Receipt: the retail customer confirms (or denies) a recorded sale.
Route::middleware('throttle:20,1')->where(['token' => '[A-Za-z0-9]{48}'])->group(function () {
    Route::get('receipt/{token}', [ReceiptController::class, 'show'])->name('receipt.show');
    Route::post('receipt/{token}', [ReceiptController::class, 'answer'])->name('receipt.answer');
});

// The book's PDFs for Lulu, through expiring signed links only.
Route::get('print-files/{product}/{kind}', PrintFileController::class)->middleware('signed')->whereIn('kind', ['interior', 'cover'])->name('print-files');

// D1 · Join: account, phone, annual plan, Books and payment.
Route::middleware(['guest', 'throttle:30,1'])->prefix('join')->name('join')->group(function () {
    Route::get('/', [JoinController::class, 'account']);
    Route::post('/', [JoinController::class, 'storeAccount'])->name('.account');
    Route::post('waitlist', [JoinController::class, 'waitlist'])->middleware('throttle:waitlist')->name('.waitlist');
    Route::get('sponsor-lookup', [JoinController::class, 'lookupSponsor'])->middleware('throttle:sponsor-lookup')->name('.sponsor.lookup');
    Route::post('sponsor', [JoinController::class, 'chooseSponsor'])->middleware('throttle:sponsor-lookup')->name('.sponsor');
    Route::get('phone', [JoinController::class, 'phone'])->name('.phone');
    Route::post('phone/send', [JoinController::class, 'sendPhoneCode'])->name('.phone.send');
    Route::post('phone/verify', [JoinController::class, 'verifyPhone'])->name('.phone.verify');
    Route::get('plan', [JoinController::class, 'plan'])->name('.plan');
    Route::post('plan', [JoinController::class, 'storePlan'])->name('.plan.store');
    Route::get('books', [JoinController::class, 'books'])->name('.books');
    Route::post('books/quote', [JoinController::class, 'quote'])->name('.books.quote');
    Route::post('books/pay', [JoinController::class, 'pay'])->middleware('throttle:checkout')->name('.books.pay');
    Route::get('resume/{token}', [JoinController::class, 'resume'])->name('.resume');
});
Route::get('join/done', [JoinController::class, 'done'])->middleware('auth')->name('join.done');

// Language (English / Español), for guests and members.
Route::post('locale', LocaleController::class)->middleware('throttle:20,1')->name('locale');

// D13 · Security & privacy, for members and staff alike.
Route::middleware('auth')->prefix('security')->name('security')->group(function () {
    Route::get('/', [SecurityController::class, 'show']);
    Route::post('sessions', [SecurityController::class, 'endSessions'])->name('.sessions');
    Route::post('recovery-codes', [SecurityController::class, 'recoveryCodes'])->middleware('throttle:5,1')->name('.recovery-codes');
    Route::post('cancel-membership', [SecurityController::class, 'cancelMembership'])->middleware('throttle:5,1')->name('.cancel-membership');
    Route::post('consent', [SecurityController::class, 'consent'])->middleware('throttle:20,1')->name('.consent');
    Route::post('privacy', [SecurityController::class, 'privacy'])->middleware('throttle:10,1')->name('.privacy');
    Route::get('privacy/{privacyRequest}/download', [SecurityController::class, 'download'])->middleware('throttle:10,1')->name('.download');
});

// Member (distributor) back office — screens D3 to D14.
Route::middleware(['auth', 'member'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::prefix('books')->name('member.books')->group(function () {
        Route::get('/', [BooksController::class, 'index']);
        Route::post('quote', [BooksController::class, 'quote'])->name('.quote');
        Route::post('buy', [BooksController::class, 'buy'])->middleware('throttle:checkout')->name('.buy');
        Route::post('card', [BooksController::class, 'changeCard'])->middleware('throttle:checkout')->name('.card');
        Route::put('address', [BooksController::class, 'changeAddress'])->name('.address');
        Route::post('skip', [BooksController::class, 'skip'])->name('.skip');
        Route::put('date', [BooksController::class, 'changeDate'])->name('.date');
        Route::post('cancel', [BooksController::class, 'cancel'])->name('.cancel');
    });
    Route::get('shop', ShopController::class)->name('member.shop');
    Route::get('orders', OrdersController::class)->name('member.orders');
    Route::get('wallet', WalletController::class)->name('member.wallet');
    Route::get('commissions', CommissionsController::class)->name('member.commissions');
    Route::get('commissions/statement/{month}', StatementController::class)->where('month', '\d{4}-\d{2}')->middleware('throttle:20,1')->name('member.statement');
    Route::post('wallet/payout-account', PayoutAccountController::class)->name('member.payout-account');
    Route::get('wallet/paymenture', PaymentureWalletController::class)->middleware('throttle:10,1')->name('member.paymenture-wallet');
    Route::post('wallet/paymenture/test-withdraw', [PaymentureWalletController::class, 'withdraw'])->middleware('throttle:20,1')->name('member.paymenture-wallet.withdraw');
    Route::get('kyc-tax', [MemberComplianceController::class, 'show'])->name('kyc-tax');
    Route::post('kyc-tax/tax-form', [MemberComplianceController::class, 'storeTaxForm'])->name('kyc-tax.tax-form');
    Route::post('kyc-tax/kyc', [MemberComplianceController::class, 'storeKyc'])->middleware('throttle:10,1')->name('kyc-tax.kyc');
    Route::post('kyc-tax/verify', [MemberComplianceController::class, 'startPaymentureKyc'])->middleware('throttle:10,1')->name('kyc-tax.verify');
    Route::post('kyc-tax/w9', [MemberComplianceController::class, 'confirmPaymentureW9'])->middleware('throttle:10,1')->name('kyc-tax.w9');
    Route::get('retail-log', [RetailLogController::class, 'show'])->name('retail-log');
    Route::post('retail-log', [RetailLogController::class, 'store'])->middleware('throttle:30,60')->name('retail-log.store');
    Route::delete('retail-log/{sale}', [RetailLogController::class, 'destroy'])->name('retail-log.destroy');
    Route::post('retail-log/attest', [RetailLogController::class, 'attest'])->name('retail-log.attest');
    Route::get('annual-fee', AnnualFeeController::class)->name('member.annual-fee');
    // D23 · Help center and assistant (Sprint 20).
    Route::get('help', [HelpController::class, 'index'])->name('member.help');
    Route::get('help/search', [HelpController::class, 'search'])->middleware('throttle:help-search')->name('member.help.search');
    Route::get('help/articles/{slug}', [HelpController::class, 'article'])->name('member.help.article');
    Route::get('help/conversation', [HelpController::class, 'conversation'])->name('member.help.conversation');
    Route::post('help/ask', [HelpController::class, 'ask'])->middleware('throttle:help-ask')->name('member.help.ask');
    Route::post('help/messages/{message}/feedback', [HelpController::class, 'feedback'])->name('member.help.feedback');
    Route::post('help/hand-off', [HelpController::class, 'handOff'])->middleware('throttle:help-handoff')->name('member.help.handoff');
    Route::get('support', [SupportController::class, 'show'])->name('member.support');
    Route::post('support', [SupportController::class, 'store'])->middleware('throttle:10,1')->name('member.support.store');
    Route::post('support/{ticket}/reply', [SupportController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:10,1')->name('member.support.reply');
    Route::post('account/confirm-code', StepUpController::class)->middleware('throttle:confirm-code')->name('member.step-up');

    Route::get('share', ShareController::class)->name('member.share');
    Route::prefix('academy')->name('member.academy')->group(function () {
        Route::get('/', [MemberAcademyController::class, 'index']);
        Route::get('{slug}', [MemberAcademyController::class, 'course'])->where('slug', '[a-z0-9-]+')->name('.course');
        Route::get('{slug}/certificate', [MemberAcademyController::class, 'certificate'])->where('slug', '[a-z0-9-]+')->middleware('throttle:20,1')->name('.certificate');
        Route::get('{slug}/lessons/{lesson}', [MemberAcademyController::class, 'lesson'])->where('slug', '[a-z0-9-]+')->whereNumber('lesson')->name('.lesson');
        Route::post('{slug}/lessons/{lesson}/complete', [MemberAcademyController::class, 'complete'])->where('slug', '[a-z0-9-]+')->whereNumber('lesson')->middleware('throttle:60,1')->name('.complete');
        Route::post('{slug}/lessons/{lesson}/answer', [MemberAcademyController::class, 'answer'])->where('slug', '[a-z0-9-]+')->whereNumber('lesson')->middleware('throttle:30,1')->name('.answer');
        Route::post('team/{member}/nudge', [MemberAcademyController::class, 'nudge'])->whereNumber('member')->middleware('throttle:30,1')->name('.nudge');
    });
    Route::prefix('website')->name('member.website')->group(function () {
        Route::get('/', [WebsiteController::class, 'show']);
        Route::get('preview', [WebsiteController::class, 'preview'])->name('.preview');
        Route::post('start', [WebsiteController::class, 'start'])->middleware('throttle:10,1')->name('.start');
        Route::put('draft', [WebsiteController::class, 'save'])->middleware('throttle:120,1')->name('.save');
        Route::post('photo', [WebsiteController::class, 'photo'])->middleware('throttle:10,1')->name('.photo');
        Route::delete('photo', [WebsiteController::class, 'removePhoto'])->name('.photo.remove');
        Route::post('publish', [WebsiteController::class, 'publish'])->middleware('throttle:10,1')->name('.publish');
        Route::post('offline', [WebsiteController::class, 'offline'])->middleware('throttle:10,1')->name('.offline');
        Route::put('questions/{lead}', [WebsiteController::class, 'question'])->whereNumber('lead')->name('.question');
    });
    Route::get('notifications', [AlertsController::class, 'index'])->name('member.notifications');
    Route::post('alerts/preference', [AlertsController::class, 'preference'])->middleware('throttle:60,1')->name('member.alerts.preference');
    Route::post('alerts/texts', [AlertsController::class, 'texts'])->middleware('throttle:10,1')->name('member.alerts.texts');
    Route::get('team/health', [CelebrationsController::class, 'health'])->name('member.team-health');
    Route::get('messages', [MessagesController::class, 'index'])->name('member.messages');
    Route::post('messages', [MessagesController::class, 'store'])->middleware('throttle:10,1')->name('member.messages.store');
    Route::put('messages/mute/{leader}', [MessagesController::class, 'mute'])->whereNumber('leader')->name('member.messages.mute');
    Route::get('events', [EventsController::class, 'index'])->name('member.events');
    Route::post('events', [EventsController::class, 'store'])->middleware('throttle:10,1')->name('member.events.store');
    Route::get('events/{event}', [EventsController::class, 'show'])->whereNumber('event')->name('member.events.show');
    Route::post('events/{event}/rsvp', [EventsController::class, 'rsvp'])->whereNumber('event')->middleware('throttle:30,1')->name('member.events.rsvp');
    Route::post('events/{event}/check-in', [EventsController::class, 'checkIn'])->whereNumber('event')->middleware('throttle:10,1')->name('member.events.checkin');
    Route::get('events/{event}/calendar.ics', [EventsController::class, 'calendar'])->whereNumber('event')->name('member.events.calendar');
    Route::put('events/{event}/replay', [EventsController::class, 'replay'])->whereNumber('event')->name('member.events.replay');
    Route::post('events/{event}/cancel', [EventsController::class, 'cancel'])->whereNumber('event')->name('member.events.cancel');
    Route::get('celebrations', [CelebrationsController::class, 'index'])->name('member.celebrations');
    Route::put('celebrations/wall', [CelebrationsController::class, 'wallChoice'])->name('member.celebrations.wall');
    Route::post('celebrations/{member}/congrats', [CelebrationsController::class, 'congrats'])->whereNumber('member')->middleware('throttle:30,1')->name('member.celebrations.congrats');
    Route::get('team/follow-ups', [TeamFollowUpController::class, 'index'])->name('member.follow-ups');
    Route::post('team/{member}/note', [TeamFollowUpController::class, 'note'])->whereNumber('member')->middleware('throttle:30,1')->name('member.team.note');
    Route::post('push/subscriptions', [PushSubscriptionController::class, 'store'])->middleware('throttle:20,1')->name('member.push.store');
    Route::delete('push/subscriptions', [PushSubscriptionController::class, 'destroy'])->middleware('throttle:20,1')->name('member.push.destroy');
    Route::get('team', [TeamController::class, 'index'])->name('member.team');
    Route::get('team/search', [TeamController::class, 'search'])->name('member.team.search');
    Route::get('team/{member}/children', [TeamController::class, 'children'])->whereNumber('member')->name('member.team.children');
    Route::get('team/{member}', [TeamController::class, 'show'])->whereNumber('member')->name('member.team.show');

});

// Super Admin back office — screens A1 to A16. Every screen checks its own capability.
Route::middleware(['auth', 'can:access-admin', 'admin.idle'])->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('can:members.view')->group(function () {
        Route::get('members', [MembersController::class, 'index'])->name('members');
        Route::get('members/{member}', [Member360Controller::class, 'show'])->whereNumber('member')->name('members.show');
        Route::post('members/{member}/notes', [Member360Controller::class, 'storeNote'])->whereNumber('member')->middleware('throttle:30,1')->name('members.notes');
        Route::put('members/{member}/notes/{note}', [Member360Controller::class, 'pinNote'])->whereNumber('member')->middleware('throttle:30,1')->name('members.notes.pin');
        Route::get('genealogy', [GenealogyController::class, 'show'])->name('genealogy');
        Route::get('genealogy/{member}/children', [GenealogyController::class, 'children'])->whereNumber('member')->name('genealogy.children');
    });

    Route::middleware(['can:members.move', 'throttle:20,1'])->prefix('genealogy/move')->name('genealogy.move')->group(function () {
        Route::post('preview', [GenealogyController::class, 'preview'])->name('.preview');
        Route::post('code', [GenealogyController::class, 'sendCode'])->name('.code');
        Route::post('/', [GenealogyController::class, 'move']);
    });

    Route::post('confirm-code', StepUpController::class)->middleware('throttle:confirm-code')->name('step-up');

    Route::middleware('can:dashboard.view')->get('/', OverviewController::class)->name('overview');
    Route::middleware('can:ledger.view')->group(function () {
        Route::get('ledger', [LedgerController::class, 'index'])->name('ledger');
        Route::get('ledger/export', [LedgerController::class, 'export'])->middleware('throttle:10,1')->name('ledger.export');
    });

    Route::middleware('can:comp_plan.view')->get('comp-plan', [CompPlanController::class, 'show'])->name('comp-plan');
    // A10 · Plan editor & simulator (Sprint 13).
    Route::middleware('can:comp_plan.view')->group(function () {
        Route::get('comp-plan/simulator', [PlanSimulatorController::class, 'index'])->name('plan-simulator');
        Route::get('comp-plan/drafts/{draft}', [PlanSimulatorController::class, 'show'])->name('plan-drafts.show');
        Route::get('comp-plan/simulations/{simulation}', [PlanSimulatorController::class, 'result'])->name('plan-simulations.show');
        Route::get('comp-plan/simulations/{simulation}/members', [PlanSimulatorController::class, 'search'])->name('plan-simulations.search');
        Route::get('comp-plan/simulations/{simulation}/members/{member}', [PlanSimulatorController::class, 'member'])->whereNumber('member')->name('plan-simulations.member');
        Route::get('comp-plan/simulations/{simulation}/csv', [PlanSimulatorController::class, 'csv'])->middleware('throttle:10,1')->name('plan-simulations.csv');
    });
    Route::middleware('can:comp_plan.change')->group(function () {
        Route::post('comp-plan/drafts', [PlanSimulatorController::class, 'create'])->middleware('throttle:20,1')->name('plan-drafts.create');
        Route::put('comp-plan/drafts/{draft}', [PlanSimulatorController::class, 'update'])->middleware('throttle:60,1')->name('plan-drafts.update');
        Route::delete('comp-plan/drafts/{draft}', [PlanSimulatorController::class, 'destroy'])->name('plan-drafts.destroy');
        Route::post('comp-plan/drafts/{draft}/simulate', [PlanSimulatorController::class, 'simulate'])->middleware('throttle:10,1')->name('plan-drafts.simulate');
        Route::post('comp-plan/drafts/{draft}/publish', [PlanSimulatorController::class, 'publish'])->middleware('throttle:confirm-code')->name('plan-drafts.publish');
    });
    Route::middleware('can:comp_plan.change')->prefix('comp-plan')->name('comp-plan')->group(function () {
        Route::put('rules', [CompPlanController::class, 'updateRules'])->name('.rules');
        Route::put('timezone', [CompPlanController::class, 'updateTimezone'])->name('.timezone');
    });

    Route::middleware('can:orders.view')->group(function () {
        Route::get('books-orders', [BooksOrdersController::class, 'index'])->name('books-orders');
        Route::get('shopify-orders', [ShopifyOrdersController::class, 'index'])->name('shopify-orders');
    });
    Route::middleware('can:orders.refund')->group(function () {
        Route::post('books-orders/{order}/resend', [BooksOrdersController::class, 'resend'])->name('books-orders.resend');
        Route::put('books-orders/{order}/address', [BooksOrdersController::class, 'fixAddress'])->name('books-orders.address');
        Route::post('shopify-orders/{order}/assign', [ShopifyOrdersController::class, 'assign'])->name('shopify-orders.assign');
    });
    Route::middleware('can:orders.refund')->prefix('refunds')->name('refunds')->group(function () {
        Route::get('/', [RefundsController::class, 'index']);
        Route::post('{order}/refund', [RefundsController::class, 'refund'])->name('.refund');
        Route::post('{order}/chargeback', [RefundsController::class, 'chargeback'])->name('.chargeback');
    });
    Route::middleware('can:payouts.manage')->prefix('payouts')->name('payouts')->group(function () {
        Route::get('/', [PayoutsController::class, 'index']);
        Route::post('prepare', [PayoutsController::class, 'prepare'])->name('.prepare');
        Route::post('auto', [PayoutsController::class, 'autoSettings'])->middleware('throttle:10,1')->name('.auto');
        Route::post('fund', [PayoutsController::class, 'fund'])->middleware('throttle:10,1')->name('.fund');
        Route::post('{batch}/approve', [PayoutsController::class, 'approve'])->name('.approve');
        Route::post('payout/{payout}/resolve', [PayoutsController::class, 'resolve'])->name('.resolve');
    });
    Route::middleware('can:overrides.set')->prefix('overrides')->name('overrides')->group(function () {
        Route::get('/', [OverridesController::class, 'index']);
        Route::post('{member}', [OverridesController::class, 'store'])->name('.store');
        Route::post('revoke/{override}', [OverridesController::class, 'revoke'])->name('.revoke');
    });
    Route::middleware('can:kyc.review')->prefix('kyc')->name('kyc')->group(function () {
        Route::get('/', [ComplianceController::class, 'index']);
        Route::post('{kind}/{id}/review', [ComplianceController::class, 'review'])->whereIn('kind', ['tax', 'kyc'])->whereNumber('id')->name('.review');
        Route::get('image/{check}/{side}', [ComplianceController::class, 'image'])->name('.image');
    });
    Route::middleware('can:integrations.manage')->post('books-product', [BooksOrdersController::class, 'updateProduct'])->name('books-product');

    Route::middleware('can:integrations.view')->get('integrations', [IntegrationsController::class, 'index'])->name('integrations');
    Route::middleware(['can:integrations.manage', 'throttle:integrations'])->prefix('integrations')->name('integrations')->group(function () {
        Route::put('{provider}/{mode}', [IntegrationsController::class, 'save'])->name('.save');
        Route::post('{provider}/{mode}/test', [IntegrationsController::class, 'test'])->name('.test');
        Route::post('{provider}/mode', [IntegrationsController::class, 'switchMode'])->name('.mode');
        Route::post('{provider}/webhooks', [IntegrationsController::class, 'registerWebhooks'])->name('.webhooks');
        Route::post('retry', [IntegrationsController::class, 'retry'])->name('.retry');
        Route::post('choose', [IntegrationsController::class, 'choose'])->name('.choose');
    });

    Route::middleware('can:staff.manage')->prefix('staff')->name('staff')->group(function () {
        Route::get('/', [StaffController::class, 'index']);
        Route::post('roles', [StaffController::class, 'storeRole'])->name('.roles.store');
        Route::put('roles/{role}', [StaffController::class, 'updateRole'])->name('.roles.update');
        Route::post('invite', [StaffController::class, 'invite'])->name('.invite');
        Route::patch('{user}', [StaffController::class, 'updateStaff'])->name('.update');
    });

    Route::middleware('can:tax.view')->group(function () {
        Route::get('tax', [TaxController::class, 'index'])->name('tax');
        Route::put('tax/threshold', [TaxController::class, 'threshold'])->name('tax.threshold');
        Route::post('tax/paymenture-reconcile', [TaxController::class, 'reconcilePaymenture'])->middleware('throttle:10,1')->name('tax.paymenture-reconcile');
        Route::post('tax/1099-export', [TaxController::class, 'export'])->middleware(['can:tax.export', 'throttle:10,1'])->name('tax.export');
    });
    Route::middleware('can:privacy.manage')->prefix('privacy')->name('privacy')->group(function () {
        Route::get('/', [PrivacyController::class, 'index']);
        Route::post('/', [PrivacyController::class, 'store'])->name('.store');
        Route::post('{privacyRequest}/complete', [PrivacyController::class, 'complete'])->name('.complete');
        Route::post('{privacyRequest}/deny', [PrivacyController::class, 'deny'])->name('.deny');
        Route::post('{privacyRequest}/extend', [PrivacyController::class, 'extend'])->name('.extend');
    });
    // A22 · Communications (Sprint 19).
    Route::middleware('can:comms.manage')->prefix('comms')->name('comms')->group(function () {
        Route::get('/', [CommsController::class, 'index']);
        Route::post('announcements', [CommsController::class, 'announce'])->middleware('throttle:10,1')->name('.announce');
        Route::post('events', [CommsController::class, 'createEvent'])->middleware('throttle:10,1')->name('.events.store');
        Route::post('broadcasts/{broadcast}/decide', [CommsController::class, 'decideBroadcast'])->name('.broadcasts.decide');
        Route::post('events/{event}/decide', [CommsController::class, 'decideEvent'])->name('.events.decide');
        Route::put('settings', [CommsController::class, 'settings'])->name('.settings');
    });

    // A25 · Countries (Sprint 22).
    Route::middleware('can:markets.manage')->prefix('countries')->name('markets')->group(function () {
        Route::get('/', [MarketsController::class, 'index']);
        Route::put('{country}', [MarketsController::class, 'update'])->where('country', '[A-Za-z]{2}')->name('.update');
        Route::post('{country}/open', [MarketsController::class, 'open'])->where('country', '[A-Za-z]{2}')->name('.open');
        Route::post('{country}/close', [MarketsController::class, 'close'])->where('country', '[A-Za-z]{2}')->name('.close');
    });

    // A24 · API & webhooks (Sprint 21).
    Route::middleware('can:api.manage')->prefix('api')->name('api')->group(function () {
        Route::get('/', [AdminApiController::class, 'index']);
        Route::post('keys', [AdminApiController::class, 'createKey'])->middleware('throttle:admin-api')->name('.keys.store');
        Route::post('keys/{key}/revoke', [AdminApiController::class, 'revokeKey'])->name('.keys.revoke');
        Route::post('endpoints', [AdminApiController::class, 'storeEndpoint'])->middleware('throttle:admin-api')->name('.endpoints.store');
        Route::put('endpoints/{endpoint}', [AdminApiController::class, 'updateEndpoint'])->name('.endpoints.update');
        Route::post('endpoints/{endpoint}/rotate', [AdminApiController::class, 'rotate'])->name('.endpoints.rotate');
        Route::post('endpoints/{endpoint}/test', [AdminApiController::class, 'test'])->middleware('throttle:admin-api')->name('.endpoints.test');
        Route::delete('endpoints/{endpoint}', [AdminApiController::class, 'destroyEndpoint'])->name('.endpoints.destroy');
        Route::post('deliveries/{delivery}/resend', [AdminApiController::class, 'resend'])->middleware('throttle:admin-api')->name('.deliveries.resend');
    });

    // A27 · Support tickets (tester round 24 Dec).
    Route::middleware('can:support.answer')->prefix('support')->name('support')->group(function () {
        Route::get('/', [SupportTicketsController::class, 'index']);
        Route::post('{ticket}/reply', [SupportTicketsController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:60,1')->name('.reply');
        Route::put('{ticket}/status', [SupportTicketsController::class, 'status'])->whereNumber('ticket')->name('.status');
    });

    // A23 · Help center (Sprint 20).
    Route::middleware('can:help.manage')->prefix('help')->name('help')->group(function () {
        Route::get('/', [AdminHelpController::class, 'index']);
        Route::post('articles', [AdminHelpController::class, 'store'])->name('.store');
        Route::put('company', [AdminHelpController::class, 'company'])->name('.company');
        Route::put('articles/{article}', [AdminHelpController::class, 'update'])->name('.update');
        Route::put('articles/{article}/publish', [AdminHelpController::class, 'publish'])->name('.publish');
        Route::post('zendesk-import', [AdminHelpController::class, 'importZendesk'])->middleware('throttle:5,1')->name('.zendesk-import');
    });

    // A21 · Recognition (Sprint 18).
    Route::middleware('can:recognition.manage')->group(function () {
        Route::get('recognition', [RecognitionController::class, 'index'])->name('recognition');
        Route::put('recognition', [RecognitionController::class, 'settings'])->name('recognition.settings');
    });

    // A20 · Academy (Sprint 17).
    Route::middleware('can:academy.manage')->prefix('academy')->name('academy')->group(function () {
        Route::get('/', [AdminAcademyController::class, 'index']);
        Route::post('/', [AdminAcademyController::class, 'store'])->middleware('throttle:20,1')->name('.store');
        Route::put('settings', [AdminAcademyController::class, 'settings'])->name('.settings');
        Route::get('{course}', [AdminAcademyController::class, 'show'])->whereNumber('course')->name('.show');
        Route::put('{course}', [AdminAcademyController::class, 'update'])->whereNumber('course')->name('.update');
        Route::post('{course}/publish', [AdminAcademyController::class, 'publish'])->whereNumber('course')->name('.publish');
        Route::post('{course}/lessons', [AdminAcademyController::class, 'saveLesson'])->whereNumber('course')->name('.lessons.store');
        Route::put('{course}/lessons/{lesson}', [AdminAcademyController::class, 'saveLesson'])->whereNumber('course')->name('.lessons.update');
        Route::delete('{course}/lessons/{lesson}', [AdminAcademyController::class, 'deleteLesson'])->whereNumber('course')->name('.lessons.destroy');
        Route::post('{course}/lessons/{lesson}/move', [AdminAcademyController::class, 'moveLesson'])->whereNumber('course')->name('.lessons.move');
    });

    // A19 · Member websites (Sprint 16).
    Route::middleware('can:sites.review')->prefix('sites')->name('sites')->group(function () {
        Route::get('/', [SiteReviewController::class, 'index']);
        Route::post('settings', [SiteReviewController::class, 'settings'])->middleware('throttle:10,1')->name('.settings');
        Route::post('banners', [SiteReviewController::class, 'saveBanner'])->middleware('throttle:30,1')->name('.banners.store');
        Route::put('banners/{banner}', [SiteReviewController::class, 'saveBanner'])->whereNumber('banner')->middleware('throttle:30,1')->name('.banners.update');
        Route::post('messages', [SiteReviewController::class, 'saveMessage'])->middleware('throttle:60,1')->name('.messages.store');
        Route::put('messages/{message}', [SiteReviewController::class, 'saveMessage'])->whereNumber('message')->middleware('throttle:60,1')->name('.messages.update');
        Route::get('{site}', [SiteReviewController::class, 'show'])->whereNumber('site')->name('.show');
        Route::get('{site}/preview', [SiteReviewController::class, 'preview'])->whereNumber('site')->name('.preview');
        Route::post('{site}/decide', [SiteReviewController::class, 'decide'])->middleware('throttle:30,1')->name('.decide');
    });

    // A18 · Income Disclosure Statement (Sprint 15).
    Route::middleware('can:income_disclosure.manage')->prefix('income-disclosure')->name('income-disclosure')->group(function () {
        Route::get('/', [IncomeDisclosureController::class, 'index']);
        Route::post('/', [IncomeDisclosureController::class, 'store'])->middleware('throttle:10,1')->name('.store');
        Route::get('{disclosure}', [IncomeDisclosureController::class, 'show'])->name('.show');
        Route::put('{disclosure}', [IncomeDisclosureController::class, 'update'])->name('.update');
        Route::post('{disclosure}/rebuild', [IncomeDisclosureController::class, 'rebuild'])->middleware('throttle:10,1')->name('.rebuild');
        Route::post('{disclosure}/publish', [IncomeDisclosureController::class, 'publish'])->middleware('throttle:10,1')->name('.publish');
        Route::delete('{disclosure}', [IncomeDisclosureController::class, 'destroy'])->name('.destroy');
    });

    // A17 · Risk review (Sprint 14).
    Route::middleware('can:risk.review')->prefix('risk')->name('risk')->group(function () {
        Route::get('/', [RiskController::class, 'index']);
        Route::get('cases/{case}', [RiskController::class, 'show'])->name('.show');
        Route::post('cases/{case}/decide', [RiskController::class, 'decide'])->middleware('throttle:30,1')->name('.decide');
        Route::post('scan', [RiskController::class, 'scan'])->middleware('throttle:6,1')->name('.scan');
        Route::put('settings', [RiskController::class, 'settings'])->middleware('throttle:10,1')->name('.settings');
    });

    // A27 · Business assistant for staff (read-only answers from live figures).
    Route::get('assistant/suggestions', [AssistantController::class, 'suggestions'])->name('assistant.suggestions');
    Route::post('assistant', [AssistantController::class, 'ask'])->middleware('throttle:assistant')->name('assistant');

    // A26 · Website builder, blog and picture library (Sprint 23).
    Route::middleware('can:website.manage')->prefix('website')->name('website')->group(function () {
        Route::get('/', [AdminWebsiteController::class, 'index']);
        Route::get('slug-check', [AdminWebsiteController::class, 'slugCheck'])->middleware('throttle:120,1')->name('.slug-check');
        Route::post('pages', [AdminWebsiteController::class, 'storePage'])->middleware('throttle:30,1')->name('.pages.store');
        Route::get('pages/{page}', [AdminWebsiteController::class, 'page'])->name('.page');
        Route::put('pages/{page}', [AdminWebsiteController::class, 'updatePage'])->middleware('throttle:60,1')->name('.page.update');
        Route::post('pages/{page}/publish', [AdminWebsiteController::class, 'publishPage'])->middleware('throttle:30,1')->name('.page.publish');
        Route::post('pages/{page}/unpublish', [AdminWebsiteController::class, 'unpublishPage'])->middleware('throttle:30,1')->name('.page.unpublish');
        Route::post('pages/{page}/discard', [AdminWebsiteController::class, 'discardPage'])->middleware('throttle:30,1')->name('.page.discard');
        Route::post('pages/{page}/reviewed', [AdminWebsiteController::class, 'reviewedPage'])->middleware('throttle:30,1')->name('.page.reviewed');
        Route::delete('pages/{page}', [AdminWebsiteController::class, 'destroyPage'])->middleware('throttle:30,1')->name('.page.destroy');
        Route::get('pages/{page}/preview', [AdminWebsiteController::class, 'previewPage'])->name('.page.preview');
        Route::post('posts', [AdminWebsiteController::class, 'storePost'])->middleware('throttle:30,1')->name('.posts.store');
        Route::get('posts/{post}', [AdminWebsiteController::class, 'post'])->name('.post');
        Route::put('posts/{post}', [AdminWebsiteController::class, 'updatePost'])->middleware('throttle:60,1')->name('.post.update');
        Route::post('posts/{post}/unpublish', [AdminWebsiteController::class, 'unpublishPost'])->middleware('throttle:30,1')->name('.post.unpublish');
        Route::delete('posts/{post}', [AdminWebsiteController::class, 'destroyPost'])->middleware('throttle:30,1')->name('.post.destroy');
        Route::post('media', [AdminWebsiteController::class, 'upload'])->middleware('throttle:60,1')->name('.media.store');
        Route::put('media/{media}', [AdminWebsiteController::class, 'describe'])->middleware('throttle:60,1')->name('.media.update');
        Route::delete('media/{media}', [AdminWebsiteController::class, 'destroyMedia'])->middleware('throttle:30,1')->name('.media.destroy');
    });

    Route::middleware('can:audit_log.view')->group(function () {
        Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log');
        Route::get('audit-log/export', [AuditLogController::class, 'export'])->middleware('throttle:10,1')->name('audit-log.export');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// D0 · Personal sponsor links: /3417 or /jane. Registered LAST so real pages always win.
Route::get('{ref}', [LandingController::class, 'sponsor'])
    ->where('ref', '[0-9]{1,10}|'.trim(UsernamePolicy::PATTERN, '/^$'))
    ->name('sponsor-link');
