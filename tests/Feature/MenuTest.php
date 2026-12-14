<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_menu_has_the_five_items_and_demo_button(): void
    {
        Setting::put('switch.blog', true);
        $html = $this->get('/products')->assertOk()->getContent();
        foreach (['>Products</a>', '>Services</a>', '<a href="/blog" class="nav-item nav-link">Blog</a>', '>Company</a>', 'Free demo', '>SW</a>',
            'href="products.html#pillpointone"', 'href="/download"', 'href="careers.html"', 'href="agents.html"', 'href="tel:+255745814072"'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertStringNotContainsString('{{NAV_BLOG}}', $html);
        $this->assertStringNotContainsString('class="nav-item nav-link">Home</a>', $html);
    }

    public function test_swahili_menu_uses_swahili_labels(): void
    {
        Setting::put('switch.blog', true);
        $html = $this->get('/sw/products')->assertOk()->getContent();
        foreach (['>Bidhaa</a>', '>Huduma</a>', '<a href="/sw/blog" class="nav-item nav-link">Blogu</a>', '>Kampuni</a>', 'Demo bure', '>EN</a>', 'href="/sw/download"'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
    }

    public function test_blog_is_hidden_from_the_menu_while_the_blog_switch_is_off(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('href="/blog" class="nav-item', $html);
        $this->assertStringNotContainsString('{{NAV_BLOG}}', $html);
    }

    public function test_menu_on_wrapped_and_404_pages_uses_absolute_links(): void
    {
        Setting::put('switch.downloads', true);
        $this->get('/download')->assertOk()->assertSee('href="/careers.html"', false)->assertSee('href="/products.html#rehopos"', false);
        $this->get('/no-such-page')->assertNotFound()->assertSee('href="/about.html"', false);
    }
}
