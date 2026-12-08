<?php

/**
 * Formas de pagamento da Pizzaria Aladdin: Dinheiro, PIX, Débito e Crédito.
 * Desativa (não apaga) "Pagamento bancário" e "Conta de cliente" (fiado) —
 * para reativar: Configurações > Tipos de pagamento, ou ATIVAS abaixo.
 *
 *   cd /var/www/aladdin && sudo -u www-data php deploy/configurar-pagamentos.php
 */

use App\Models\PaymentType;
use App\Models\Role;
use App\Models\User;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make( Illuminate\Contracts\Console\Kernel::class )->bootstrap();

$admin = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::ADMIN ) )->orderBy( 'id' )->firstOrFail();

// identifier => [rótulo, ordem]
const ATIVAS = [
    'cash-payment' => ['Dinheiro', 0],
    'pix-payment' => ['PIX', 1],
    'debit-card-payment' => ['Cartão de Débito', 2],
    'credit-card-payment' => ['Cartão de Crédito', 3],
];
const DESATIVADAS = ['bank-payment', 'account-payment'];

foreach ( ATIVAS as $identifier => [$label, $priority] ) {
    $tipo = PaymentType::where( 'identifier', $identifier )->first() ?? new PaymentType;
    $novo = ! $tipo->exists;
    $tipo->identifier = $identifier;
    $tipo->label = $label;
    $tipo->priority = $priority;
    $tipo->active = true;
    if ( $novo ) {
        $tipo->readonly = false;
        $tipo->author_id = $admin->id;
    }
    $tipo->save();
}

PaymentType::whereIn( 'identifier', DESATIVADAS )->update( ['active' => false] );

foreach ( PaymentType::orderBy( 'active', 'desc' )->orderBy( 'priority' )->get() as $tipo ) {
    printf( "  %-22s %s\n", $tipo->label, $tipo->active ? 'ativa' : 'desativada' );
}
