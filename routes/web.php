<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\GoController;
use App\Http\Controllers\LeadController;
use Illuminate\Http\Request;
use App\Http\Controllers\PostController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SiteController;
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

// ---------------------------------------------------------------- Owner admin (email + password, or SMS code)
Route::prefix('admin')->group(function () {
    Route::get('/login', [Admin\LoginController::class, 'show']);
    Route::post('/login/password', [Admin\LoginController::class, 'password'])->middleware('throttle:10,10');
    Route::post('/login/send', [Admin\LoginController::class, 'send'])->middleware('throttle:3,10');
    Route::post('/login/verify', [Admin\LoginController::class, 'verify'])->middleware('throttle:10,10');
    Route::get('/login/confirm', [Admin\LoginController::class, 'confirmForm']);
    Route::post('/login/confirm', [Admin\LoginController::class, 'confirm'])->middleware('throttle:10,10');

    Route::middleware('owner')->group(function () {
        Route::get('/', [Admin\DashboardController::class, 'index']);
        Route::get('/password', [Admin\LoginController::class, 'editPassword']);
        Route::post('/password', [Admin\LoginController::class, 'updatePassword'])->middleware('throttle:5,10');
        Route::post('/logout', [Admin\LoginController::class, 'logout']);
        Route::post('/switch/{key}', [Admin\DashboardController::class, 'toggle'])->where('key', '[a-z_]+');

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

        Route::get('/posts', [Admin\PostsController::class, 'index']);
        Route::post('/posts/move-slot', [Admin\PostsController::class, 'moveSlot']);
        Route::post('/posts/pause-slot', [Admin\PostsController::class, 'pauseSlot']);
        Route::get('/posts/{post}', [Admin\PostsController::class, 'show'])->whereNumber('post');
        Route::post('/posts/{post}', [Admin\PostsController::class, 'update'])->whereNumber('post');
        Route::post('/posts/{post}/pause', [Admin\PostsController::class, 'pause'])->whereNumber('post');
        Route::post('/posts/{post}/resume', [Admin\PostsController::class, 'resume'])->whereNumber('post');
        Route::post('/posts/{post}/publish-now', [Admin\PostsController::class, 'publishNow'])->whereNumber('post');
        Route::post('/targets/{target}/skip', [Admin\PostsController::class, 'skip']);
        Route::post('/targets/{target}/unskip', [Admin\PostsController::class, 'unskip']);
        Route::post('/targets/{target}/caption', [Admin\PostsController::class, 'caption']);

        Route::get('/leads', [Admin\LeadsController::class, 'index']);
        Route::get('/leads.csv', [Admin\LeadsController::class, 'export']);
        Route::post('/leads/{lead}', [Admin\LeadsController::class, 'update']);
        Route::get('/stats', [Admin\StatsController::class, 'index']);
        Route::get('/audit', [Admin\AuditController::class, 'index']);
        Route::get('/server', [Admin\ServerController::class, 'index']);
        Route::get('/security', [Admin\SecurityController::class, 'index']);
        Route::post('/security/totp/start', [Admin\SecurityController::class, 'start']);
        Route::post('/security/totp/on', [Admin\SecurityController::class, 'enable'])->middleware('throttle:10,10');
        Route::post('/security/totp/off', [Admin\SecurityController::class, 'disable'])->middleware('throttle:5,10');
        Route::post('/security/recovery-codes', [Admin\SecurityController::class, 'newCodes'])->middleware('throttle:5,10');
        Route::post('/security/sign-out-everywhere', [Admin\SecurityController::class, 'signOutEverywhere']);

        Route::get('/today', [Admin\TodayController::class, 'index']);
        Route::post('/targets/{target}/done', [Admin\TodayController::class, 'done']);
        Route::post('/targets/{target}/retry', [Admin\TodayController::class, 'retry']);

        Route::get('/connect/tiktok', [Admin\TikTokController::class, 'connect']);
        Route::get('/connect/tiktok/callback', [Admin\TikTokController::class, 'callback']);
        Route::post('/connect/tiktok/disconnect', [Admin\TikTokController::class, 'disconnect']);
        Route::get('/tiktok/post', [Admin\TikTokController::class, 'create']);
        Route::post('/tiktok/post', [Admin\TikTokController::class, 'store'])->middleware('throttle:10,1');
        Route::get('/tiktok/status/{publishId}', [Admin\TikTokController::class, 'status'])->where('publishId', '[A-Za-z0-9._~-]{1,64}');
    });
});

Route::fallback([SiteController::class, 'notFound']);
