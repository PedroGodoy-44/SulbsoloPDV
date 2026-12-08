<?php

namespace Tests\Feature;

use App\Classes\Output;
use App\Events\RenderHeaderEvent;
use Tests\TestCase;

class AladdinThemeRenderHeaderListenerTest extends TestCase
{
    public function test_header_output_includes_aladdin_theme_and_favicon(): void
    {
        $output = (string) Output::dispatch( RenderHeaderEvent::class, 'ns.dashboard.home' );

        $this->assertStringContainsString( 'aladdin/tema.css?v=', $output );
        $this->assertStringContainsString( 'aladdin/favicon.png', $output );
    }

    public function test_theme_only_overrides_the_light_theme(): void
    {
        $css = file_get_contents( public_path( 'aladdin/tema.css' ) );

        $this->assertStringContainsString( 'html[data-theme="light"]', $css );
        $this->assertStringContainsString( 'html.light', $css );
        $this->assertStringContainsString( '--color-primary', $css );
        $this->assertStringNotContainsString( ':root', $css );
    }
}
