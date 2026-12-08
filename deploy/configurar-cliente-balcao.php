<?php

/**
 * Cria o grupo "Clientes" e o cliente padrão "Cliente Balcão" e os define como
 * padrão do PDV: venda de balcão sai sem escolher cliente; na entrega o caixa
 * troca para o cliente real (nome, telefone, endereço).
 *
 *   cd /var/www/aladdin && sudo -u www-data php deploy/configurar-cliente-balcao.php
 *
 * Pode rodar de novo: reaproveita grupo e cliente se já existirem.
 */

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Role;
use App\Models\User;
use App\Services\CustomerService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make( Illuminate\Contracts\Console\Kernel::class )->bootstrap();

$admin = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::ADMIN ) )->orderBy( 'id' )->firstOrFail();
Auth::login( $admin );

$service = app( CustomerService::class );

$grupo = CustomerGroup::where( 'name', 'Clientes' )->first();
if ( ! $grupo ) {
    $service->createGroup( ['name' => 'Clientes', 'description' => 'Grupo padrão da Pizzaria Aladdin'] );
    $grupo = CustomerGroup::where( 'name', 'Clientes' )->firstOrFail();
}

$email = 'balcao@aladdin.sintaxtec.com.br';
$cliente = Customer::byEmail( $email )->first();
if ( ! $cliente ) {
    $service->create( [
        'first_name' => 'Cliente Balcão',
        'username' => $email,
        'email' => $email,
        'password' => Hash::make( Str::random( 32 ) ),
        'active' => true,
        'group_id' => $grupo->id,
        'address' => ['billing' => [], 'shipping' => []],
    ] );
    $cliente = Customer::byEmail( $email )->firstOrFail();
}

ns()->option->set( 'ns_customers_default_group', $grupo->id );
ns()->option->set( 'ns_customers_default', $cliente->id );

printf( "Grupo padrão: %s (#%d) | Cliente padrão: %s (#%d)\n", $grupo->name, $grupo->id, $cliente->first_name, $cliente->id );
