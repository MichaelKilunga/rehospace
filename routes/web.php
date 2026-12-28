<?php

use App\Http\Controllers\AcademyController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\Account;
use App\Http\Controllers\Admin;
use App\Models\AcademyLearner;
use App\Models\AcademyLesson;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\GoController;
use App\Http\Controllers\FamiliaEmailController;
use App\Http\Controllers\JoinController;
use App\Http\Controllers\LeadController;
use Illuminate\Http\Request;
use App\Http\Controllers\LearnController;
use App\Http\Controllers\PaymentsCheckController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ProfessionalController;
use App\Http\Controllers\ProgrammeController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\ToolsController;
use App\Http\Controllers\VideoController;
use Illuminate\Support\Facades\Route;

$pages = 'about|products|services|careers|agents|pillpointone-agents|contact|privacy|terms';

// ---------------------------------------------------------------- Old template names (from _redirects)
Route::get('/service.html', fn () => redirect('/services', 301));
Route::get('/blog.html', fn () => redirect('/blog', 301));

// ---------------------------------------------------------------- The original pages
Route::get('/', [SiteController::class, 'en']);
Route::get('/{page}.html', [SiteController::class, 'htmlRedirect'])->where('page', "index|$pages");
Route::get('/sw', [SiteController::class, 'sw']);
Route::get('/sw/{page}.html', [SiteController::class, 'swHtmlRedirect'])->where('page', "index|$pages");
Route::get('/sw/{page}', [SiteController::class, 'sw'])->where('page', $pages);
Route::get('/{page}', [SiteController::class, 'en'])->where('page', $pages);

// Pages with their own address in each language: /solutions/shop and /sw/suluhisho/duka
foreach (config('site.paths') as $key => $path) {
    Route::get('/'.$path['en'], fn () => app(SiteController::class)->en($key));
    Route::get('/sw/'.$path['sw'], fn () => app(SiteController::class)->sw($key));
}
Route::get('/suluhisho', fn () => redirect('/sw/suluhisho', 301));

// ---------------------------------------------------------------- For search engines
Route::get('/sitemap.xml', [SeoController::class, 'sitemap']);
Route::get('/feed.xml', [SeoController::class, 'feed']);
Route::get('/{key}.txt', [SeoController::class, 'indexNowKey'])->where('key', '[a-f0-9]{32}');

// ---------------------------------------------------------------- Blog, share links, click tracking
Route::get('/blog', [PostController::class, 'index'])->defaults('lang', 'en');
Route::get('/sw/blog', [PostController::class, 'index'])->defaults('lang', 'sw');
Route::get('/blog/{slug}', fn (string $slug) => app(PostController::class)->show('en', $slug))->where('slug', '[a-z0-9-]+');
Route::get('/sw/blog/{slug}', fn (string $slug) => app(PostController::class)->show('sw', $slug))->where('slug', '[a-z0-9-]+');
Route::get('/p/{code}', [PostController::class, 'share'])->where('code', '[A-Za-z0-9]{2,16}');
Route::get('/go/{code}', GoController::class)->where('code', '[A-Za-z0-9]{2,16}')->middleware('throttle:60,1');

Route::post('/lead', [LeadController::class, 'store'])->middleware('throttle:10,1');
Route::get('/x/{code}', [LeadController::class, 'stopForm'])->where('code', '\d{1,12}-[a-f0-9]{8}')->middleware('throttle:30,1');
Route::post('/x/{code}', [LeadController::class, 'stop'])->where('code', '\d{1,12}-[a-f0-9]{8}')->middleware('throttle:30,1');

// ---------------------------------------------------------------- Free tools (switch "tools")
Route::get('/tools', fn () => app(ToolsController::class)->index('en'));
Route::get('/sw/zana', fn () => app(ToolsController::class)->index('sw'));
Route::get('/tools/{slug}', fn (string $slug) => app(ToolsController::class)->show('en', $slug))->where('slug', '[a-z-]+');
Route::get('/sw/zana/{slug}', fn (string $slug) => app(ToolsController::class)->show('sw', $slug))->where('slug', '[a-z-]+');
Route::get('/zana', fn () => redirect('/sw/zana', 301));

// ---------------------------------------------------------------- Videos on YouTube (switch "videos")
Route::get('/videos', fn (Request $r) => app(VideoController::class)->index($r, 'en'));
Route::get('/sw/videos', fn (Request $r) => app(VideoController::class)->index($r, 'sw'));
Route::get('/video', fn () => redirect('/sw/videos', 301));

// ---------------------------------------------------------------- Digital payments, GN 158C (switch "payments_campaign")
Route::get('/digital-payments', fn (Request $r) => app(PaymentsCheckController::class)->show($r, 'en'));
Route::get('/sw/malipo-kidijitali', fn (Request $r) => app(PaymentsCheckController::class)->show($r, 'sw'));
Route::get('/malipo-kidijitali', fn () => redirect('/sw/malipo-kidijitali', 301));
Route::get('/malipo', fn () => redirect('/sw/malipo-kidijitali', 301));

// ---------------------------------------------------------------- Familia ya RehoSpace (subscribers): join and stop, by SMS code
Route::get('/jiunge', fn () => redirect('/sw/join', 301));
Route::get('/acha', fn () => redirect('/sw/stop', 301));
Route::get('/duka', fn () => redirect('/sw/store', 301));
Route::get('/store/order/{reference}/status', [StoreController::class, 'status'])->where('reference', 'RS[A-F0-9]{14}')->middleware('throttle:40,1');
Route::get('/store/{slug}/read/file', [StoreController::class, 'readFile'])->where('slug', '[a-z0-9-]+')->middleware('throttle:30,10');
Route::get('/store/{slug}/sample', [StoreController::class, 'sample'])->where('slug', '[a-z0-9-]+')->middleware('throttle:20,10');
Route::get('/shule', fn () => redirect('/sw/academy', 301));
Route::get('/academy/order/{reference}/status', [AcademyController::class, 'status'])->where('reference', 'RA[A-F0-9]{14}')->middleware('throttle:40,1');
Route::get('/academy/lesson/{lesson}/file', [AcademyController::class, 'file'])->whereNumber('lesson')->middleware('throttle:30,10');
Route::get('/mafunzo', fn () => redirect('/sw/programmes', 301));
Route::get('/jifunze', fn () => redirect('/sw/learn', 301));
Route::get('/partners/me/agreement', [ProfessionalController::class, 'signed']);
Route::get('/a/{code}', [AgentController::class, 'link'])->where('code', '[A-Za-z0-9]{4,12}')->middleware('throttle:60,1');
Route::get('/order/{token}/status', [OrderController::class, 'status'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:40,1');
Route::post('/api/programmes/applications', [ProgrammeController::class, 'webhook'])->middleware('throttle:120,1');
Route::get('/programmes/pay/{token}/status', [ProgrammeController::class, 'status'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:40,1');
Route::post('/webhooks/snippe', [StoreController::class, 'webhook'])->middleware('throttle:60,1');
foreach (['en' => '', 'sw' => '/sw'] as $lang => $pre) {
    Route::get("$pre/familia", fn (Request $r) => app(JoinController::class)->familia($r, $lang));
    Route::post("$pre/familia/signin", fn (Request $r) => app()->call([app(JoinController::class), 'signin'], ['request' => $r, 'lang' => $lang]))->middleware('throttle:6,10');
    Route::get("$pre/familia/signin/confirm", fn (Request $r) => app(JoinController::class)->signinConfirmForm($r, $lang));
    Route::post("$pre/familia/signin/confirm", fn (Request $r) => app(JoinController::class)->signinConfirm($r, $lang))->middleware('throttle:15,10');
    Route::post("$pre/familia/signout", fn (Request $r) => app(JoinController::class)->signout($r, $lang));

    // Learning store (switch "store")
    Route::get("$pre/store", fn () => app(StoreController::class)->index($lang));
    Route::get("$pre/store/order/{reference}", fn (Request $r, string $reference) => app(StoreController::class)->order($r, $lang, $reference))->where('reference', 'RS[A-F0-9]{14}');
    Route::get("$pre/store/{slug}", fn (Request $r, string $slug) => app(StoreController::class)->show($r, $lang, $slug))->where('slug', '[a-z0-9-]+');
    Route::post("$pre/store/{slug}/buy", fn (Request $r, string $slug) => app()->call([app(StoreController::class), 'buy'], ['request' => $r, 'lang' => $lang, 'slug' => $slug]))->where('slug', '[a-z0-9-]+')->middleware('throttle:10,10');
    Route::get("$pre/store/{slug}/download", fn (Request $r, string $slug) => app()->call([app(StoreController::class), 'download'], ['request' => $r, 'lang' => $lang, 'slug' => $slug]))->where('slug', '[a-z0-9-]+')->middleware('throttle:20,10');
    Route::get("$pre/store/{slug}/read", fn (Request $r, string $slug) => app(StoreController::class)->read($r, $lang, $slug))->where('slug', '[a-z0-9-]+');

    // Programmes: IPT, internships, short courses (switch "programmes")
    // Client payment links, hardware kits, the agent's own area (switches "client_orders", "kits", "agents")
    Route::get("$pre/order/{token}", fn (string $token) => app(OrderController::class)->show($lang, $token))->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:60,1');
    Route::post("$pre/order/{token}", fn (Request $r, string $token) => app()->call([app(OrderController::class), 'pay'], ['request' => $r, 'lang' => $lang, 'token' => $token]))->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:10,10');
    Route::get("$pre/kits", fn () => app(OrderController::class)->kits($lang));
    Route::get("$pre/agent", fn (Request $r) => app(AgentController::class)->area($r, $lang));
    Route::get($lang === 'sw' ? '/sw/alika' : '/refer', fn (Request $r) => app(AgentController::class)->refer($r, $lang));
    Route::post($lang === 'sw' ? '/sw/alika' : '/refer', fn (Request $r) => app(AgentController::class)->getLink($r, $lang))->middleware('throttle:10,10');
    Route::post("$pre/agent/client", fn (Request $r) => app()->call([app(AgentController::class), 'addClient'], ['request' => $r, 'lang' => $lang]))->middleware('throttle:20,10');

    // RehoSpace Partners and talent (switches "partners", "talent")
    foreach (['partners' => 'partner', 'talent' => 'talent'] as $path => $kind) {
        Route::get("$pre/$path", fn () => app(ProfessionalController::class)->index($lang, $kind));
        Route::get("$pre/$path/me", fn (Request $r) => app(ProfessionalController::class)->mine($r, $lang, $kind));
        Route::post("$pre/$path/me", fn (Request $r) => app()->call([app(ProfessionalController::class), 'save'], ['request' => $r, 'lang' => $lang, 'kind' => $kind]))->middleware('throttle:10,10');
    }
    Route::post("$pre/partners/me/code", fn (Request $r) => app()->call([app(ProfessionalController::class), 'code'], ['request' => $r, 'lang' => $lang]))->middleware('throttle:10,10');
    Route::post("$pre/partners/me/sign", fn (Request $r) => app()->call([app(ProfessionalController::class), 'sign'], ['request' => $r, 'lang' => $lang]))->middleware('throttle:10,10');
    Route::get("$pre/partners/{slug}", fn (string $slug) => app(ProfessionalController::class)->show($lang, $slug))->where('slug', '[a-z0-9-]{6,80}');

    // Free lessons (switch "learning")
    Route::get("$pre/learn", fn (Request $r) => app(LearnController::class)->index($r, $lang));
    Route::get("$pre/learn/stop/{token}", fn (string $token) => app(LearnController::class)->stopForm($lang, $token))->where('token', '[A-Za-z0-9]{32}');
    Route::post("$pre/learn/stop/{token}", fn (string $token) => app()->call([app(LearnController::class), 'stop'], ['lang' => $lang, 'token' => $token]))->where('token', '[A-Za-z0-9]{32}');
    Route::get("$pre/learn/{course}", fn (Request $r, string $course) => app(LearnController::class)->course($r, $lang, $course))->where('course', '[a-z0-9-]{1,80}');
    Route::post("$pre/learn/{course}/sms", fn (Request $r, string $course) => app()->call([app(LearnController::class), 'enrol'], ['request' => $r, 'lang' => $lang, 'slug' => $course]))->where('course', '[a-z0-9-]{1,80}')->middleware('throttle:10,10');
    Route::get("$pre/learn/{course}/{lesson}", fn (Request $r, string $course, string $lesson) => app(LearnController::class)->lesson($r, $lang, $course, $lesson))->where(['course' => '[a-z0-9-]{1,80}', 'lesson' => '[a-z0-9-]{1,80}']);

    Route::get("$pre/programmes", fn () => app(ProgrammeController::class)->index($lang));
    Route::get("$pre/programmes/pay/{token}", fn (Request $r, string $token) => app(ProgrammeController::class)->payPage($r, $lang, $token))->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:30,1');
    Route::post("$pre/programmes/pay/{token}", fn (Request $r, string $token) => app()->call([app(ProgrammeController::class), 'pay'], ['request' => $r, 'lang' => $lang, 'token' => $token]))->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:10,10');

    // Reho Academy (switch "academy")
    Route::get("$pre/academy", fn (Request $r) => app(AcademyController::class)->index($r, $lang));
    Route::get("$pre/academy/account", fn (Request $r) => app(AcademyController::class)->account($r, $lang));
    Route::post("$pre/academy/children", fn (Request $r) => app(AcademyController::class)->addChild($r, $lang))->middleware('throttle:10,10');
    Route::post("$pre/academy/enrol", fn (Request $r) => app(AcademyController::class)->enrolSelf($r, $lang))->middleware('throttle:10,10');
    Route::post("$pre/academy/learners/{learner}/pin", fn (Request $r, AcademyLearner $learner) => app(AcademyController::class)->changePin($r, $lang, $learner))->whereNumber('learner')->middleware('throttle:10,10');
    Route::post("$pre/academy/pay", fn (Request $r) => app()->call([app(AcademyController::class), 'pay'], ['request' => $r, 'lang' => $lang]))->middleware('throttle:10,10');
    Route::get("$pre/academy/order/{reference}", fn (Request $r, string $reference) => app(AcademyController::class)->order($r, $lang, $reference))->where('reference', 'RA[A-F0-9]{14}');
    Route::get("$pre/academy/kids", fn (Request $r) => app(AcademyController::class)->kidsForm($r, $lang));
    Route::post("$pre/academy/kids", fn (Request $r) => app(AcademyController::class)->kidsSignin($r, $lang))->middleware('throttle:20,10');
    Route::post("$pre/academy/kids/signout", fn (Request $r) => app(AcademyController::class)->kidsSignout($r, $lang));
    Route::get("$pre/academy/learn", fn (Request $r) => app(AcademyController::class)->learn($r, $lang));
    Route::get("$pre/academy/lesson/{lesson}", fn (Request $r, AcademyLesson $lesson) => app(AcademyController::class)->lesson($r, $lang, $lesson))->whereNumber('lesson');
    Route::post("$pre/academy/lesson/{lesson}/done", fn (Request $r, AcademyLesson $lesson) => app(AcademyController::class)->done($r, $lang, $lesson))->whereNumber('lesson');
    Route::get("$pre/join", fn (Request $r) => app(JoinController::class)->form($r, $lang));
    Route::post("$pre/join", fn (Request $r) => app()->call([app(JoinController::class), 'store'], ['request' => $r, 'lang' => $lang]))->middleware('throttle:6,10');
    Route::get("$pre/join/confirm", fn (Request $r) => app(JoinController::class)->confirmForm($r, $lang));
    Route::post("$pre/join/confirm", fn (Request $r) => app(JoinController::class)->confirm($r, $lang))->middleware('throttle:15,10');
    Route::post("$pre/join/resend", fn (Request $r) => app()->call([app(JoinController::class), 'resend'], ['request' => $r, 'lang' => $lang]))->middleware('throttle:4,10');
    $signed = ['id' => '\d{1,12}', 'exp' => '\d{1,12}', 'sig' => '[a-f0-9]{64}'];
    Route::get("$pre/familia/email/confirm/{id}/{exp}/{sig}", fn (int $id, int $exp, string $sig) => app(FamiliaEmailController::class)->confirmForm($lang, $id, $exp, $sig))->where($signed);
    Route::post("$pre/familia/email/confirm/{id}/{exp}/{sig}", fn (int $id, int $exp, string $sig) => app(FamiliaEmailController::class)->confirm($lang, $id, $exp, $sig))->where($signed);
    Route::get("$pre/familia/email/stop/{id}/{sig}", fn (int $id, string $sig) => app(FamiliaEmailController::class)->stopForm($lang, $id, $sig))->where($signed);
    Route::post("$pre/familia/email/stop/{id}/{sig}", fn (int $id, string $sig) => app(FamiliaEmailController::class)->stop($lang, $id, $sig))->where($signed);
    Route::get("$pre/stop", fn () => app(JoinController::class)->stopForm($lang));
    Route::post("$pre/stop", fn (Request $r) => app()->call([app(JoinController::class), 'stop'], ['request' => $r, 'lang' => $lang]))->middleware('throttle:6,10');
    Route::get("$pre/stop/confirm", fn (Request $r) => app(JoinController::class)->stopConfirmForm($r, $lang));
    Route::post("$pre/stop/confirm", fn (Request $r) => app(JoinController::class)->stopConfirm($r, $lang))->middleware('throttle:15,10');
}

// ---------------------------------------------------------------- Free downloads of the offline apps
$apps = 'rehopos|pillpointone';
Route::get('/download', [DownloadController::class, 'index'])->defaults('lang', 'en');
Route::get('/sw/download', [DownloadController::class, 'index'])->defaults('lang', 'sw');
Route::get('/download/{product}', fn (Request $r, string $product) => app(DownloadController::class)->show($r, 'en', $product))->where('product', $apps);
Route::get('/sw/download/{product}', fn (Request $r, string $product) => app(DownloadController::class)->show($r, 'sw', $product))->where('product', $apps);
Route::post('/download/{product}', fn (Request $r, string $product) => app()->call([app(DownloadController::class), 'store'], ['request' => $r, 'lang' => 'en', 'product' => $product]))->where('product', $apps)->middleware('throttle:10,1');
Route::post('/sw/download/{product}', fn (Request $r, string $product) => app()->call([app(DownloadController::class), 'store'], ['request' => $r, 'lang' => 'sw', 'product' => $product]))->where('product', $apps)->middleware('throttle:10,1');
Route::get('/d/{code}', fn (string $code) => app(DownloadController::class)->ready('en', $code))->where('code', '[A-Za-z0-9]{6}');
Route::get('/sw/d/{code}', fn (string $code) => app(DownloadController::class)->ready('sw', $code))->where('code', '[A-Za-z0-9]{6}');
Route::get('/download-file/{code}', [DownloadController::class, 'get'])->name('download.get')->middleware(['signed', 'throttle:20,1']);

// ---------------------------------------------------------------- RehoSpace accounts (customers): /account and /sw/account
// Off until the owner switches "accounts" on. "Sign in with RehoSpace" (/oauth/*, Passport) sends people here to sign in.
foreach (['en' => '', 'sw' => '/sw'] as $lang => $pre) {
    Route::middleware(\App\Http\Middleware\AccountsOn::class)->group(function () use ($lang, $pre) {
        $A = Account\AccountController::class;
        Route::get("$pre/account", fn (Request $r) => app($A)->show($r, $lang));
        Route::post("$pre/account/password", fn (Request $r) => app($A)->password($r, $lang))->middleware('throttle:8,10');
        Route::post("$pre/account/code", fn (Request $r) => app()->call([app($A), 'sendCode'], ['request' => $r, 'lang' => $lang]))->middleware('throttle:6,10');
        Route::get("$pre/account/code", fn (Request $r) => app($A)->codeForm($r, $lang));
        Route::post("$pre/account/code/confirm", fn (Request $r) => app($A)->confirm($r, $lang))->middleware('throttle:15,10');
        Route::get("$pre/account/continue", fn (Request $r) => app($A)->continueForm($r, $lang));
        Route::post("$pre/account/continue", fn (Request $r) => app($A)->continueAs($r, $lang));
        Route::get("$pre/account/welcome", fn (Request $r) => app($A)->welcome($r, $lang));
        Route::post("$pre/account/welcome", fn (Request $r) => app($A)->saveWelcome($r, $lang));
        Route::get("$pre/account/details", fn (Request $r) => app($A)->details($r, $lang));
        Route::post("$pre/account/details", fn (Request $r) => app($A)->saveDetails($r, $lang))->middleware('throttle:20,10');
        Route::post("$pre/account/signout", fn (Request $r) => app($A)->signout($r, $lang));
        Route::post("$pre/account/more", fn (Request $r) => app($A)->more($r, $lang));
        $O = Account\OffersController::class;
        Route::post("$pre/account/offers/{offer}/go", fn (Request $r, int $offer) => app($O)->go($r, $lang, $offer))->whereNumber('offer');
        Route::post("$pre/account/offers/{offer}/hide", fn (Request $r, int $offer) => app($O)->hide($r, $lang, $offer))->whereNumber('offer');
        Route::post("$pre/account/bundles/{bundle}", fn (Request $r, int $bundle) => app($O)->bundle($r, $lang, $bundle))->whereNumber('bundle')->middleware('throttle:10,10');
    });
}

// Stop link at the end of every offer SMS (works without signing in)
Route::get('/stop/{token}', fn (string $token) => app(Account\OffersController::class)->stop($token))->where('token', '[A-Za-z0-9]{10}')->middleware('throttle:30,1');

// ---------------------------------------------------------------- RehoSpace Workspace (phase 2W): /account/workspace and /sw/account/workspace
// Customers connect their own TikTok and schedule posts. Off until the owner switches "workspace" (and "accounts") on.
Route::middleware([\App\Http\Middleware\AccountsOn::class, \App\Http\Middleware\WorkspaceOn::class])->group(function () {
    $W = Account\WorkspaceController::class;
    // One TikTok callback for both languages: it must match the redirect URI registered with TikTok.
    Route::get('/account/workspace/tiktok/callback', fn (Request $r) => app($W)->callback($r));
    foreach (['en' => '', 'sw' => '/sw'] as $lang => $pre) {
        Route::get("$pre/account/workspace", fn (Request $r) => app($W)->index($r, $lang));
        Route::get("$pre/account/workspace/tiktok/connect", fn (Request $r) => app($W)->connect($r, $lang))->middleware('throttle:10,10');
        Route::post("$pre/account/workspace/tiktok/{account}/disconnect", fn (Request $r, int $account) => app($W)->disconnect($r, $lang, $account))->whereNumber('account');
        Route::get("$pre/account/workspace/tiktok/{account}/new", fn (Request $r, int $account) => app($W)->create($r, $lang, $account))->whereNumber('account');
        Route::post("$pre/account/workspace/tiktok/{account}/new", fn (Request $r, int $account) => app($W)->store($r, $lang, $account))->whereNumber('account')->middleware('throttle:20,60');
        Route::post("$pre/account/workspace/posts/{post}/cancel", fn (Request $r, int $post) => app($W)->cancel($r, $lang, $post))->whereNumber('post');
        Route::post("$pre/account/workspace/posts/{post}/retry", fn (Request $r, int $post) => app($W)->retry($r, $lang, $post))->whereNumber('post')->middleware('throttle:10,10');
    }
});

// ---------------------------------------------------------------- Admin: the owner and staff (email + password, or SMS code)
// Each page is tied to an area and level (App\Support\Access); 'admin:owner' pages are for the owner only.
Route::prefix('admin')->group(function () {
    Route::get('/login', [Admin\LoginController::class, 'show']);
    Route::post('/login/password', [Admin\LoginController::class, 'password'])->middleware('throttle:10,10');
    Route::post('/login/send', [Admin\LoginController::class, 'send'])->middleware('throttle:3,10');
    Route::post('/login/verify', [Admin\LoginController::class, 'verify'])->middleware('throttle:10,10');
    Route::get('/login/confirm', [Admin\LoginController::class, 'confirmForm']);
    Route::post('/login/confirm', [Admin\LoginController::class, 'confirm'])->middleware('throttle:10,10');
    Route::get('/invite/{token}', [Admin\InviteController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,10');
    Route::post('/invite/{token}', [Admin\InviteController::class, 'store'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,10');

    // Anyone signed in
    Route::middleware('admin')->group(function () {
        Route::get('/', [Admin\DashboardController::class, 'index']);
        Route::post('/logout', [Admin\LoginController::class, 'logout']);
        Route::get('/me', [Admin\MeController::class, 'index']);
        Route::post('/me/password', [Admin\MeController::class, 'password'])->middleware('throttle:5,10');
        Route::post('/me/hand-posting', [Admin\MeController::class, 'handPosting']);
        Route::post('/me/totp/start', [Admin\MeController::class, 'totpStart']);
        Route::post('/me/totp/on', [Admin\MeController::class, 'totpOn'])->middleware('throttle:10,10');
        Route::post('/me/totp/off', [Admin\MeController::class, 'totpOff'])->middleware('throttle:5,10');
        Route::post('/view-as/stop', [Admin\ViewAsController::class, 'stopStaff']);
    });

    Route::middleware('admin:today,view')->get('/today', [Admin\TodayController::class, 'index']);
    Route::middleware('admin:today,edit')->group(function () {
        Route::post('/targets/{target}/done', [Admin\TodayController::class, 'done']);
        Route::post('/targets/{target}/retry', [Admin\TodayController::class, 'retry']);
        Route::post('/posts/{post}/done-by-hand', [Admin\TodayController::class, 'doneAll'])->whereNumber('post');
    });

    Route::middleware('admin:posts,view')->group(function () {
        Route::get('/posts', [Admin\PostsController::class, 'index']);
        Route::get('/posts/{post}', [Admin\PostsController::class, 'show'])->whereNumber('post');
        Route::get('/videos', [Admin\VideosAdminController::class, 'index']);
        Route::get('/music', [Admin\MusicController::class, 'index']);
        Route::get('/articles', [Admin\ArticlesController::class, 'index']);
        Route::get('/music/{track}/listen', [Admin\MusicController::class, 'listen'])->whereNumber('track');
    });
    Route::middleware('admin:posts,edit')->group(function () {
        Route::post('/videos', [Admin\VideosAdminController::class, 'store']);
        Route::post('/music', [Admin\MusicController::class, 'store']);
        Route::get('/articles/new', [Admin\ArticlesController::class, 'edit']);
        Route::post('/articles', [Admin\ArticlesController::class, 'save']);
        Route::get('/articles/{post}', [Admin\ArticlesController::class, 'edit'])->whereNumber('post');
        Route::post('/articles/{post}', [Admin\ArticlesController::class, 'save'])->whereNumber('post');
        Route::post('/articles/{post}/delete', [Admin\ArticlesController::class, 'destroy'])->whereNumber('post');
        Route::post('/music/{track}', [Admin\MusicController::class, 'update'])->whereNumber('track');
        Route::post('/music/{track}/delete', [Admin\MusicController::class, 'destroy'])->whereNumber('track');
        Route::post('/posts/{post}/music', [Admin\MusicController::class, 'choose'])->whereNumber('post');
        Route::post('/videos/{video}', [Admin\VideosAdminController::class, 'update'])->whereNumber('video');
        Route::post('/videos/{video}/delete', [Admin\VideosAdminController::class, 'destroy'])->whereNumber('video');
        Route::post('/posts/{post}/youtube', [Admin\PostsController::class, 'youtube'])->whereNumber('post');
        Route::get('/posts/new', [Admin\NewPostController::class, 'create']);
        Route::post('/posts/new', [Admin\NewPostController::class, 'store']);
        Route::post('/posts/move-slot', [Admin\PostsController::class, 'moveSlot']);
        Route::post('/posts/pause-slot', [Admin\PostsController::class, 'pauseSlot']);
        Route::post('/posts/{post}', [Admin\PostsController::class, 'update'])->whereNumber('post');
        Route::post('/posts/{post}/pause', [Admin\PostsController::class, 'pause'])->whereNumber('post');
        Route::post('/posts/{post}/resume', [Admin\PostsController::class, 'resume'])->whereNumber('post');
        Route::post('/posts/{post}/publish-now', [Admin\PostsController::class, 'publishNow'])->whereNumber('post');
        Route::post('/targets/{target}/skip', [Admin\PostsController::class, 'skip']);
        Route::post('/targets/{target}/unskip', [Admin\PostsController::class, 'unskip']);
        Route::post('/targets/{target}/caption', [Admin\PostsController::class, 'caption']);
    });

    Route::middleware('admin:leads,view')->get('/leads', [Admin\LeadsController::class, 'index']);
    Route::middleware('admin:leads,edit')->group(function () {
        Route::get('/leads.csv', [Admin\LeadsController::class, 'export']);
        Route::post('/leads/{lead}', [Admin\LeadsController::class, 'update']);
    });
    Route::middleware('admin:subscribers,view')->get('/subscribers', [Admin\SubscribersController::class, 'index']);
    Route::middleware('admin:subscribers,edit')->group(function () {
        Route::get('/subscribers.csv', [Admin\SubscribersController::class, 'export']);
        Route::post('/subscribers/bounced', [Admin\SubscribersController::class, 'bounced']);
        Route::post('/subscribers/{subscriber}/delete', [Admin\SubscribersController::class, 'destroy'])->whereNumber('subscriber');
    });
    Route::middleware('admin:messages,view')->group(function () {
        Route::get('/messages', [Admin\MessagesController::class, 'index']);
        Route::get('/messages/{message}', [Admin\MessagesController::class, 'show'])->whereNumber('message');
    });
    Route::middleware('admin:messages,edit')->group(function () {
        Route::get('/messages/new', [Admin\MessagesController::class, 'create']);
        Route::post('/messages', [Admin\MessagesController::class, 'store']);
        Route::get('/messages/{message}/edit', [Admin\MessagesController::class, 'edit'])->whereNumber('message');
        Route::post('/messages/{message}', [Admin\MessagesController::class, 'update'])->whereNumber('message');
        Route::post('/messages/{message}/delete', [Admin\MessagesController::class, 'destroy'])->whereNumber('message');
        Route::post('/messages/{message}/test-email', [Admin\MessagesController::class, 'testEmail'])->whereNumber('message')->middleware('throttle:10,10');
        Route::post('/messages/{message}/send', [Admin\MessagesController::class, 'send'])->whereNumber('message')->middleware('throttle:10,10');
    });
    Route::middleware('admin:store,view')->group(function () {
        Route::get('/store', [Admin\StoreAdminController::class, 'index']);
        Route::get('/store/orders/{order}', [Admin\StoreAdminController::class, 'order'])->whereNumber('order');
        Route::post('/store/orders/{order}/check', [Admin\StoreAdminController::class, 'sync'])->whereNumber('order')->middleware('throttle:20,1');
    });
    Route::middleware('admin:store,edit')->group(function () {
        Route::post('/store/orders/{order}/refund', [Admin\StoreAdminController::class, 'refund'])->whereNumber('order');
        Route::get('/store/products/new', [Admin\StoreAdminController::class, 'create']);
        Route::post('/store/products', [Admin\StoreAdminController::class, 'store']);
        Route::get('/store/products/{product}', [Admin\StoreAdminController::class, 'edit'])->whereNumber('product');
        Route::post('/store/products/{product}', [Admin\StoreAdminController::class, 'update'])->whereNumber('product');
        Route::post('/store/coupons', [Admin\StoreAdminController::class, 'coupon']);
        Route::post('/store/coupons/{coupon}/toggle', [Admin\StoreAdminController::class, 'toggleCoupon'])->whereNumber('coupon');
    });
    Route::middleware('admin:orders,view')->group(function () {
        Route::get('/orders', [Admin\OrdersAdminController::class, 'index']);
        Route::get('/orders/{order}', [Admin\OrdersAdminController::class, 'show'])->whereNumber('order');
        Route::post('/orders/payments/{payment}/check', [Admin\OrdersAdminController::class, 'check'])->whereNumber('payment')->middleware('throttle:20,1');
    });
    Route::middleware('admin:orders,edit')->group(function () {
        Route::get('/orders/new', [Admin\OrdersAdminController::class, 'create']);
        Route::post('/orders', [Admin\OrdersAdminController::class, 'store']);
        Route::get('/orders/{order}/edit', [Admin\OrdersAdminController::class, 'edit'])->whereNumber('order');
        Route::post('/orders/{order}/edit', [Admin\OrdersAdminController::class, 'update'])->whereNumber('order');
        Route::post('/orders/{order}/act', [Admin\OrdersAdminController::class, 'act'])->whereNumber('order')->middleware('throttle:20,1');
        Route::post('/orders/kits', [Admin\OrdersAdminController::class, 'saveKit']);
        Route::post('/orders/kits/{kit}', [Admin\OrdersAdminController::class, 'saveKit'])->whereNumber('kit');
    });
    Route::middleware('admin:agents,view')->group(function () {
        Route::get('/agents', [Admin\AgentsAdminController::class, 'index']);
        Route::get('/agents/{agent}', [Admin\AgentsAdminController::class, 'show'])->whereNumber('agent');
    });
    Route::middleware('admin:partners,view')->group(function () {
        Route::get('/partners', [Admin\PartnersAdminController::class, 'index']);
        Route::get('/partners/{person}', [Admin\PartnersAdminController::class, 'show'])->whereNumber('person');
        Route::get('/partners/{person}/agreement', [Admin\PartnersAdminController::class, 'signed'])->whereNumber('person');
    });
    Route::middleware('admin:partners,edit')->group(function () {
        Route::post('/partners/{person}/act', [Admin\PartnersAdminController::class, 'act'])->whereNumber('person')->middleware('throttle:20,1');
        Route::post('/payouts/partner/{id}', fn (Request $r, int $id) => app()->call([app(Admin\AgentsAdminController::class), 'payout'], ['request' => $r, 'type' => 'partner', 'id' => $id]))->whereNumber('id');
    });
    Route::middleware('admin:agents,edit')->group(function () {
        Route::post('/agents', [Admin\AgentsAdminController::class, 'store'])->middleware('throttle:20,10');
        Route::post('/agents/sales/{sale}/cancel', [Admin\AgentsAdminController::class, 'cancelSale'])->whereNumber('sale');
        Route::post('/agents/{agent}/clients', [Admin\AgentsAdminController::class, 'linkClient'])->whereNumber('agent');
        Route::post('/agents/{agent}/toggle', [Admin\AgentsAdminController::class, 'toggle'])->whereNumber('agent');
        Route::post('/payouts/agent/{id}', fn (Request $r, int $id) => app()->call([app(Admin\AgentsAdminController::class), 'payout'], ['request' => $r, 'type' => 'agent', 'id' => $id]))->whereNumber('id');
    });
    Route::middleware('admin:learning,view')->group(function () {
        Route::get('/learning', [Admin\LearningAdminController::class, 'index']);
        Route::get('/learning/courses/{course}', [Admin\LearningAdminController::class, 'course'])->whereNumber('course');
    });
    Route::middleware('admin:learning,edit')->group(function () {
        Route::post('/learning/courses', [Admin\LearningAdminController::class, 'createCourse']);
        Route::post('/learning/courses/{course}', [Admin\LearningAdminController::class, 'updateCourse'])->whereNumber('course');
        Route::get('/learning/courses/{course}/lessons/new', [Admin\LearningAdminController::class, 'newLesson'])->whereNumber('course');
        Route::get('/learning/lessons/{lesson}', [Admin\LearningAdminController::class, 'editLesson'])->whereNumber('lesson');
        Route::post('/learning/courses/{course}/lessons', [Admin\LearningAdminController::class, 'createLesson'])->whereNumber('course');
        Route::post('/learning/lessons/{lesson}', [Admin\LearningAdminController::class, 'updateLesson'])->whereNumber('lesson');
        Route::post('/learning/lessons/{lesson}/announce', [Admin\LearningAdminController::class, 'announce'])->whereNumber('lesson');
    });
    Route::middleware('admin:website,view')->group(function () {
        Route::get('/website', [Admin\WebsiteController::class, 'index']);
        Route::get('/website/preview/{version}', [Admin\WebsiteController::class, 'preview'])->whereNumber('version');
        Route::get('/website/diff/{version}', [Admin\WebsiteController::class, 'diff'])->whereNumber('version');
        Route::get('/website/{lang}/{page}', [Admin\WebsiteController::class, 'edit'])->where(['lang' => 'en|sw', 'page' => '_head|_footer|[a-z0-9-]+']);
    });
    Route::middleware('admin:website,edit')->group(function () {
        Route::post('/website/{lang}/{page}', [Admin\WebsiteController::class, 'save'])->where(['lang' => 'en|sw', 'page' => '_head|_footer|[a-z0-9-]+'])->middleware('throttle:30,1');
        Route::post('/website/{lang}/{page}/restore', [Admin\WebsiteController::class, 'restore'])->where(['lang' => 'en|sw', 'page' => '_head|_footer|[a-z0-9-]+']);
        Route::post('/website/{lang}/{page}/discard', [Admin\WebsiteController::class, 'discard'])->where(['lang' => 'en|sw', 'page' => '_head|_footer|[a-z0-9-]+']);
        Route::post('/website/{lang}/{page}/hide', [Admin\WebsiteController::class, 'hide'])->where(['lang' => 'en|sw', 'page' => '_head|_footer|[a-z0-9-]+']);
    });
    Route::middleware('admin:programmes,view')->group(function () {
        Route::get('/programmes', [Admin\ProgrammesAdminController::class, 'index']);
        Route::get('/programmes/{programme}', [Admin\ProgrammesAdminController::class, 'show'])->whereNumber('programme');
        Route::post('/programmes/payments/{payment}/check', [Admin\ProgrammesAdminController::class, 'check'])->whereNumber('payment')->middleware('throttle:20,1');
    });
    Route::middleware('admin:programmes,edit')->group(function () {
        Route::get('/programmes/new', [Admin\ProgrammesAdminController::class, 'create']);
        Route::post('/programmes', [Admin\ProgrammesAdminController::class, 'store']);
        Route::get('/programmes/{programme}/edit', [Admin\ProgrammesAdminController::class, 'edit'])->whereNumber('programme');
        Route::post('/programmes/{programme}/edit', [Admin\ProgrammesAdminController::class, 'update'])->whereNumber('programme');
        Route::get('/programmes/{programme}/applications.csv', [Admin\ProgrammesAdminController::class, 'export'])->whereNumber('programme');
        Route::post('/programmes/applications/{application}/accept', [Admin\ProgrammesAdminController::class, 'accept'])->whereNumber('application');
        Route::post('/programmes/applications/{application}/decline', [Admin\ProgrammesAdminController::class, 'decline'])->whereNumber('application');
        Route::post('/programmes/applications/{application}/admit', [Admin\ProgrammesAdminController::class, 'admit'])->whereNumber('application');
    });
    Route::middleware('admin:academy,view')->group(function () {
        Route::get('/academy', [Admin\AcademyAdminController::class, 'index']);
        Route::get('/academy/tracks/{track}', [Admin\AcademyAdminController::class, 'track'])->whereNumber('track');
        Route::get('/academy/courses/{course}', [Admin\AcademyAdminController::class, 'course'])->whereNumber('course');
        Route::get('/academy/learners/{learner}', [Admin\AcademyAdminController::class, 'learner'])->whereNumber('learner');
        Route::get('/academy/orders/{order}', [Admin\AcademyAdminController::class, 'order'])->whereNumber('order');
        Route::post('/academy/orders/{order}/check', [Admin\AcademyAdminController::class, 'sync'])->whereNumber('order')->middleware('throttle:20,1');
    });
    Route::middleware('admin:academy,edit')->group(function () {
        Route::post('/academy/tracks/{track}', [Admin\AcademyAdminController::class, 'updateTrack'])->whereNumber('track');
        Route::post('/academy/tracks/{track}/courses', [Admin\AcademyAdminController::class, 'addCourse'])->whereNumber('track');
        Route::post('/academy/terms', [Admin\AcademyAdminController::class, 'addTerm']);
        Route::post('/academy/terms/{term}/delete', [Admin\AcademyAdminController::class, 'deleteTerm'])->whereNumber('term');
        Route::post('/academy/courses/{course}', [Admin\AcademyAdminController::class, 'updateCourse'])->whereNumber('course');
        Route::get('/academy/courses/{course}/lessons/new', [Admin\AcademyAdminController::class, 'newLesson'])->whereNumber('course');
        Route::post('/academy/courses/{course}/lessons', [Admin\AcademyAdminController::class, 'storeLesson'])->whereNumber('course');
        Route::get('/academy/lessons/{lesson}', [Admin\AcademyAdminController::class, 'lesson'])->whereNumber('lesson');
        Route::post('/academy/lessons/{lesson}', [Admin\AcademyAdminController::class, 'updateLesson'])->whereNumber('lesson');
        Route::post('/academy/learners/{learner}/access', [Admin\AcademyAdminController::class, 'giveAccess'])->whereNumber('learner');
        Route::post('/academy/learners/{learner}/toggle', [Admin\AcademyAdminController::class, 'toggleLearner'])->whereNumber('learner');
        Route::post('/academy/orders/{order}/refund', [Admin\AcademyAdminController::class, 'refund'])->whereNumber('order');
    });
    Route::middleware('admin:workspace,view')->get('/workspace', [Admin\WorkspaceController::class, 'index']);
    Route::middleware('admin:workspace,edit')->group(function () {
        Route::post('/workspace/posts/{post}/cancel', [Admin\WorkspaceController::class, 'cancel'])->whereNumber('post');
        Route::post('/workspace/accounts/{account}/disconnect', [Admin\WorkspaceController::class, 'disconnect'])->whereNumber('account');
    });
    Route::middleware('admin:customers,view')->group(function () {
        Route::get('/customers', [Admin\CustomersController::class, 'index']);
        Route::get('/customers/{customer}', [Admin\CustomersController::class, 'show'])->whereNumber('customer');
    });
    Route::middleware('admin:customers,edit')->group(function () {
        Route::post('/customers', [Admin\CustomersController::class, 'store'])->middleware('throttle:30,10');
        Route::post('/customers/{customer}', [Admin\CustomersController::class, 'update'])->whereNumber('customer');
        Route::post('/customers/{customer}/hold', [Admin\CustomersController::class, 'block'])->whereNumber('customer');
        Route::post('/customers/{customer}/links', [Admin\CustomersController::class, 'link'])->whereNumber('customer');
        Route::post('/customers/{customer}/links/{link}', [Admin\CustomersController::class, 'updateLink'])->whereNumber(['customer', 'link']);
        Route::post('/customers/{customer}/links/{link}/delete', [Admin\CustomersController::class, 'unlink'])->whereNumber(['customer', 'link']);
    });

    Route::middleware('admin:offers,view')->group(function () {
        Route::get('/offers', [Admin\OffersController::class, 'index']);
        Route::get('/offers/{offer}', [Admin\OffersController::class, 'show'])->whereNumber('offer');
    });
    Route::middleware('admin:offers,edit')->group(function () {
        Route::post('/offers', [Admin\OffersController::class, 'saveOffer']);
        Route::post('/offers/{offer}', [Admin\OffersController::class, 'saveOffer'])->whereNumber('offer');
        Route::post('/offers/{offer}/sms', [Admin\OffersController::class, 'sms'])->whereNumber('offer')->middleware('throttle:5,10');
        Route::post('/offers/{offer}/contact/{customer}', [Admin\OffersController::class, 'contact'])->whereNumber(['offer', 'customer']);
        Route::post('/bundles', [Admin\OffersController::class, 'saveBundle']);
        Route::post('/bundles/{bundle}', [Admin\OffersController::class, 'saveBundle'])->whereNumber('bundle');
        Route::post('/referrals/credits', [Admin\OffersController::class, 'credits']);
        Route::post('/referrals/{referral}/given', [Admin\OffersController::class, 'give'])->whereNumber('referral');
    });

    Route::middleware('admin:stats,view')->get('/stats', [Admin\StatsController::class, 'index']);
    Route::middleware('admin:visitors,view')->group(function () {
        Route::get('/visitors', [Admin\VisitorsController::class, 'index']);
        Route::get('/visitors.csv', [Admin\VisitorsController::class, 'export']);
    });
    Route::middleware('admin:audit,view')->get('/audit', [Admin\AuditController::class, 'index']);
    Route::middleware('admin:server,view')->get('/server', [Admin\ServerController::class, 'index']);

    // The owner only
    Route::middleware('admin:owner')->group(function () {
        Route::get('/password', [Admin\LoginController::class, 'editPassword']);
        Route::post('/password', [Admin\LoginController::class, 'updatePassword'])->middleware('throttle:5,10');
        Route::post('/switch/{key}', [Admin\DashboardController::class, 'toggle'])->where('key', '[a-z_]+');

        Route::get('/staff', [Admin\StaffController::class, 'index']);
        Route::post('/staff', [Admin\StaffController::class, 'store'])->middleware('throttle:20,10');
        Route::get('/staff/{user}', [Admin\StaffController::class, 'edit'])->whereNumber('user');
        Route::post('/staff/{user}', [Admin\StaffController::class, 'update'])->whereNumber('user');
        Route::post('/staff/{user}/toggle', [Admin\StaffController::class, 'toggle'])->whereNumber('user');
        Route::post('/staff/{user}/sign-out', [Admin\StaffController::class, 'signOut'])->whereNumber('user');
        Route::post('/staff/{user}/reset-totp', [Admin\StaffController::class, 'resetTotp'])->whereNumber('user');
        Route::post('/staff/{user}/invite', [Admin\StaffController::class, 'invite'])->whereNumber('user')->middleware('throttle:10,10');
        Route::post('/staff/{user}/view-as', [Admin\ViewAsController::class, 'staff'])->whereNumber('user');
        Route::post('/subscribers/{subscriber}/view-as', [Admin\ViewAsController::class, 'member'])->whereNumber('subscriber');
        Route::post('/partners/agreement', [Admin\PartnersAdminController::class, 'agreement']);
        Route::get('/money', [Admin\MoneyController::class, 'index']);
        Route::post('/agents/rates', [Admin\AgentsAdminController::class, 'rates']);
        Route::post('/programmes/secret', [Admin\ProgrammesAdminController::class, 'secret']);
        Route::post('/academy/learners/{learner}/view-as', [Admin\AcademyAdminController::class, 'viewAs'])->whereNumber('learner');
        Route::get('/roles', [Admin\RolesController::class, 'index']);
        Route::post('/roles', [Admin\RolesController::class, 'store']);
        Route::post('/roles/{role}', [Admin\RolesController::class, 'update'])->whereNumber('role');
        Route::post('/roles/{role}/delete', [Admin\RolesController::class, 'destroy'])->whereNumber('role');
        Route::post('/messages/daily-limit', [Admin\MessagesController::class, 'limit']);

        Route::post('/connect/{platform}/check', [Admin\DashboardController::class, 'check'])->whereIn('platform', ['meta', 'linkedin', 'pinterest', 'tiktok', 'google'])->middleware('throttle:20,10');
        Route::get('/connect/meta', [Admin\MetaController::class, 'connect']);
        Route::get('/connect/meta/callback', [Admin\MetaController::class, 'callback']);
        Route::get('/connect/meta/pages', [Admin\MetaController::class, 'pages']);
        Route::post('/connect/meta/pages', [Admin\MetaController::class, 'choose']);
        Route::post('/connect/meta/disconnect', [Admin\MetaController::class, 'disconnect']);

        Route::get('/connect/linkedin', [Admin\LinkedInController::class, 'connect']);
        Route::get('/connect/linkedin/callback', [Admin\LinkedInController::class, 'callback']);
        Route::post('/connect/linkedin/disconnect', [Admin\LinkedInController::class, 'disconnect']);
        Route::get('/connect/pinterest', [Admin\PinterestController::class, 'connect']);
        Route::get('/connect/pinterest/callback', [Admin\PinterestController::class, 'callback']);
        Route::get('/connect/pinterest/boards', [Admin\PinterestController::class, 'boards']);
        Route::post('/connect/pinterest/boards', [Admin\PinterestController::class, 'choose']);
        Route::post('/connect/pinterest/disconnect', [Admin\PinterestController::class, 'disconnect']);
        Route::post('/connect/pinterest/test', [Admin\PinterestController::class, 'test'])->middleware('throttle:5,10');
        Route::get('/connect/google', [Admin\GoogleBusinessController::class, 'connect']);
        Route::get('/connect/google/callback', [Admin\GoogleBusinessController::class, 'callback']);
        Route::get('/connect/google/business', [Admin\GoogleBusinessController::class, 'businesses']);
        Route::post('/connect/google/business', [Admin\GoogleBusinessController::class, 'choose']);
        Route::post('/connect/google/disconnect', [Admin\GoogleBusinessController::class, 'disconnect']);
        Route::post('/connect/google/test', [Admin\GoogleBusinessController::class, 'test'])->middleware('throttle:5,10');

        Route::get('/payments', [Admin\PaymentsController::class, 'index']);
        Route::post('/payments/snippe', [Admin\PaymentsController::class, 'save'])->middleware('throttle:10,10');
        Route::post('/payments/snippe/test', [Admin\PaymentsController::class, 'test'])->middleware('throttle:10,10');
        Route::post('/payments/snippe/remove', [Admin\PaymentsController::class, 'remove']);
        Route::post('/payments/app/{payment}/check', [Admin\PaymentsController::class, 'checkApp'])->whereNumber('payment')->middleware('throttle:30,1');

        Route::get('/security', [Admin\SecurityController::class, 'index']);
        Route::post('/security/totp/start', [Admin\SecurityController::class, 'start']);
        Route::post('/security/totp/on', [Admin\SecurityController::class, 'enable'])->middleware('throttle:10,10');
        Route::post('/security/totp/off', [Admin\SecurityController::class, 'disable'])->middleware('throttle:5,10');
        Route::post('/security/recovery-codes', [Admin\SecurityController::class, 'newCodes'])->middleware('throttle:5,10');
        Route::post('/security/sign-out-everywhere', [Admin\SecurityController::class, 'signOutEverywhere']);

        Route::get('/connect/tiktok', [Admin\TikTokController::class, 'connect']);
        Route::get('/connect/tiktok/callback', [Admin\TikTokController::class, 'callback']);
        Route::post('/connect/tiktok/disconnect', [Admin\TikTokController::class, 'disconnect']);
        Route::get('/tiktok/post', [Admin\TikTokController::class, 'create']);
        Route::get('/tiktok/auto', [Admin\TikTokController::class, 'auto']);
        Route::post('/tiktok/auto', [Admin\TikTokController::class, 'saveAuto']);
        Route::post('/tiktok/post', [Admin\TikTokController::class, 'store'])->middleware('throttle:10,1');
        Route::get('/tiktok/status/{publishId}', [Admin\TikTokController::class, 'status'])->where('publishId', '[A-Za-z0-9._~-]{1,64}');
    });
});

Route::fallback([SiteController::class, 'notFound']);
