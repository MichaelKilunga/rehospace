<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The old Cloudflare site's URLs keep working, with the same SEO tags and headers. */
class SiteRoutesTest extends TestCase
{
    public static function pages(): array
    {
        $rows = [];
        foreach (['about', 'products', 'services', 'careers', 'agents', 'pillpointone-agents', 'contact', 'privacy', 'terms'] as $p) {
            $rows["en $p"] = ["/$p", "https://rehospace.com/$p", "https://rehospace.com/sw/$p"];
            $rows["sw $p"] = ["/sw/$p", "https://rehospace.com/sw/$p", "https://rehospace.com/sw/$p"];
        }
        $rows['en home'] = ['/', 'https://rehospace.com/', 'https://rehospace.com/sw/'];
        $rows['sw home'] = ['/sw/', 'https://rehospace.com/sw/', 'https://rehospace.com/sw/'];

        return $rows;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function test_page_renders_with_canonical_and_hreflang(string $url, string $canonical, string $sw): void
    {
        $res = $this->get($url);

        $res->assertOk();
        $res->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $html = $res->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="'.$canonical.'">', $html);
        $this->assertStringContainsString('<link rel="alternate" hreflang="sw" href="'.$sw.'">', $html);
        $this->assertStringNotContainsString('{{', $html, 'a placeholder was left in the page');
    }

    /** Owner rule (Dec 2026): no prices on the public site; they change in January. */
    public function test_home_and_products_pages_show_no_prices(): void
    {
        foreach (['/', '/products', '/sw/', '/sw/products'] as $url) {
            $html = $this->get($url)->getContent();
            // The sample receipt drawn on the products page is the only amount left.
            $html = str_replace('<span>TZS 14,500</span>', '', $html);
            $this->assertDoesNotMatchRegularExpression('/TZS|"price":|\/ ?(month|mwezi)\b/i', $html, "$url still shows a price");
        }
    }

    public function test_security_headers_are_sent(): void
    {
        $res = $this->get('/');

        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $res->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $res->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_html_links_redirect_to_clean_paths(): void
    {
        $this->get('/products.html')->assertRedirect('/products')->assertStatus(301);
        $this->get('/index.html')->assertRedirect('/')->assertStatus(301);
        $this->get('/sw/products.html')->assertRedirect('/sw/products')->assertStatus(301);
        $this->get('/sw/index.html')->assertRedirect('/sw/')->assertStatus(301);
        $this->get('/service.html')->assertRedirect('/services')->assertStatus(301);
    }

    public function test_sw_home_without_slash_names_the_slash_url_as_canonical(): void
    {
        $this->get('/sw')->assertOk()->assertSee('<link rel="canonical" href="https://rehospace.com/sw/">', false);
    }

    public function test_unknown_page_gets_the_site_404(): void
    {
        $res = $this->get('/no-such-page');

        $res->assertNotFound();
        $this->assertStringContainsString('Page Not Found | RehoSpace Enterprise', $res->getContent());
    }
}
