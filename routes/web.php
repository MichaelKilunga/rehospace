<?php

use App\Http\Controllers\GoController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

$pages = 'about|products|services|careers|agents|contact';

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

// ---------------------------------------------------------------- Blog, share links, click tracking
Route::get('/blog', [PostController::class, 'index'])->defaults('lang', 'en');
Route::get('/sw/blog', [PostController::class, 'index'])->defaults('lang', 'sw');
Route::get('/blog/{slug}', fn (string $slug) => app(PostController::class)->show('en', $slug))->where('slug', '[a-z0-9-]+');
Route::get('/sw/blog/{slug}', fn (string $slug) => app(PostController::class)->show('sw', $slug))->where('slug', '[a-z0-9-]+');
Route::get('/p/{code}', [PostController::class, 'share'])->where('code', '[A-Za-z0-9]{2,16}');
Route::get('/go/{code}', GoController::class)->where('code', '[A-Za-z0-9]{2,16}')->middleware('throttle:60,1');

Route::fallback([SiteController::class, 'notFound']);
