<?php

namespace Tests\Unit;

use Tests\TestCase;

class MenuSimplePublicViewTest extends TestCase
{
    public function test_language_switch_keeps_guest_on_the_menu_page(): void
    {
        $view = file_get_contents(base_path('Modules/Reservation/resources/views/order/menuSimple.blade.php'));

        $this->assertIsString($view);
        $this->assertStringContainsString("'redirect' => url()->full()", $view);
        $this->assertStringContainsString('set_locale', $view);
        $this->assertSame(1, substr_count($view, "route('set_locale'"));
    }

    public function test_category_sections_are_not_opacity_hidden_as_a_block(): void
    {
        $view = file_get_contents(base_path('Modules/Reservation/resources/views/order/menuSimple.blade.php'));
        $css = file_get_contents(base_path('public/assets/css/menu-simple-pro.css'));

        $this->assertIsString($view);
        $this->assertIsString($css);
        $this->assertStringContainsString('id="category-{{ $category->id }}" class="my-5 px-2 category-section"', $view);
        $this->assertStringNotContainsString('class="my-5 px-2 category-section ms-reveal"', $view);
        $this->assertStringContainsString('js-reveal-pending', $css);
        $this->assertStringContainsString('scroll-margin-top', $css);
    }

    public function test_set_locale_route_uses_same_host_redirect_or_referer(): void
    {
        $routes = file_get_contents(base_path('routes/web.php'));
        $this->assertIsString($routes);
        $this->assertStringContainsString("request()->query('redirect')", $routes);
        $this->assertStringContainsString("request()->headers->get('referer')", $routes);
        $this->assertStringContainsString('Same-host only', $routes);
    }
}
