<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_menu_has_the_five_menus_language_and_sign_in(): void
    {
        Setting::put('switch.blog', true);
        $html = $this->get('/products')->assertOk()->getContent();
        foreach (['>Solutions</a>', '>Products</a>', '>Services</a>', '>Resources</a>', '<a class="dropdown-item" href="/blog">', '>Company</a>', '>SW</a>', 'href="/solutions/pharmacy"',
            'href="products.html#pillpointone"', 'href="/download"', 'href="careers.html"', 'href="agents.html"', 'href="tel:+255745814072"'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertStringNotContainsString('{{NAV_RESOURCES}}', $html);
        $this->assertStringNotContainsString('Free demo', $html, 'no demo button in the bar');
        $this->assertStringNotContainsString('class="topbar', $html);
    }

    public function test_swahili_menu_uses_swahili_labels(): void
    {
        Setting::put('switch.blog', true);
        $html = $this->get('/sw/products')->assertOk()->getContent();
        foreach (['>Suluhisho</a>', '>Bidhaa</a>', '>Huduma</a>', '>Jifunze</a>', '<a class="dropdown-item" href="/sw/blog">', '>Kampuni</a>', '>EN</a>', 'href="/sw/download"', 'href="/sw/suluhisho/duka-la-dawa"'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
    }

    public function test_blog_is_hidden_from_the_menu_while_the_blog_switch_is_off(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('href="/blog"', $html);
        $this->assertStringNotContainsString('>Resources</a>', $html, 'no empty menu while every part is off');
        $this->assertStringNotContainsString('{{NAV_RESOURCES}}', $html);
    }

    public function test_menu_on_wrapped_and_404_pages_uses_absolute_links(): void
    {
        Setting::put('switch.downloads', true);
        $this->get('/download')->assertOk()->assertSee('href="/careers.html"', false)->assertSee('href="/products.html#rehopos"', false);
        $this->get('/no-such-page')->assertNotFound()->assertSee('href="/about.html"', false);
    }
}
