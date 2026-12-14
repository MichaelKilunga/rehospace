<?php

namespace App\Http\Controllers;

use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The original hand-written pages. URLs match the old Cloudflare site:
 * clean paths (/products, /sw/products), the sw index at /sw/, and *.html
 * links answered with a permanent redirect to the clean path.
 */
class SiteController extends Controller
{
    public function en(string $page = 'index'): Response
    {
        return $this->show('en', $page);
    }

    /** The Kiswahili home answers at /sw and /sw/; its canonical tag names /sw/. */
    public function sw(string $page = 'index'): Response
    {
        return $this->show('sw', $page);
    }

    public function htmlRedirect(string $page)
    {
        return redirect($page === 'index' ? '/' : "/$page", 301);
    }

    public function swHtmlRedirect(string $page)
    {
        return redirect($page === 'index' ? '/sw/' : "/sw/$page", 301);
    }

    public function notFound(): Response
    {
        return $this->show('en', '404', 404);
    }

    private function show(string $lang, string $page, int $status = 200): Response
    {
        abort_unless(SitePage::exists($lang, $page), 404);
        if (SitePage::hidden($lang, $page)) {
            return $this->show('en', '404', 404);
        }

        return response(SitePage::render($lang, $page), $status)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }
}
