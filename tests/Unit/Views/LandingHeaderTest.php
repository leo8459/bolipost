<?php

namespace Tests\Unit\Views;

use App\Models\Cliente;
use Tests\TestCase;

class LandingHeaderTest extends TestCase
{
    public function test_client_login_links_stay_on_the_current_environment(): void
    {
        $html = view('partials.landing-header', [
            'landingNewsTicker' => [],
        ])->render();

        $this->assertSame(2, substr_count($html, 'href="/clientes/login"'));
        $this->assertMatchesRegularExpression(
            '/class="btn btn-delivery-express" href="\/clientes\/login">\s*Generar envío Delivery Express\s*<\/a>/',
            $html,
        );
        $this->assertStringNotContainsString('trackingbo.correos.gob.bo/clientes/login', $html);
    }

    public function test_delivery_express_button_opens_the_panel_for_signed_in_clients(): void
    {
        $this->actingAs(new Cliente, 'cliente');

        $html = view('partials.landing-header')->render();

        $this->assertMatchesRegularExpression(
            '/class="btn btn-delivery-express" href="\/clientes\/dashboard">\s*Generar envío Delivery Express\s*<\/a>/',
            $html,
        );
    }
}
