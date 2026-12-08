<?php

namespace App\Listeners;

use App\Events\RenderHeaderEvent;

/**
 * Injeta o tema da Pizzaria Aladdin (cores da logo) e o favicon em todas as
 * páginas que disparam o RenderHeaderEvent (painel, PDV, login).
 */
class AladdinThemeRenderHeaderListener
{
    public function handle( RenderHeaderEvent $event ): void
    {
        $themePath = public_path( 'aladdin/tema.css' );

        if ( ! is_file( $themePath ) ) {
            return;
        }

        $version = filemtime( $themePath );

        $event->output->addOutput(
            '<link rel="stylesheet" href="' . e( asset( 'aladdin/tema.css' ) ) . '?v=' . $version . '">'
            . '<link rel="icon" type="image/png" href="' . e( asset( 'aladdin/favicon.png' ) ) . '">'
        );
    }
}
