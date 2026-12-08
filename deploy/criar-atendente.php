<?php

/**
 * Cria o perfil "Atendente Aladdin" (só o necessário para operar o caixa) e o
 * usuário "caixa". Liga a liberação por QR code para descontos/cancelamentos.
 *
 *   cd /var/www/aladdin && sudo -u www-data php deploy/criar-atendente.php
 *
 * Pode rodar de novo: reaplica as permissões do perfil e não recria o usuário.
 * A senha do usuário novo é gravada em /var/www/.aladdin-caixa-senha (0600).
 */

use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Services\UsersService;
use Illuminate\Support\Facades\Hash;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make( Illuminate\Contracts\Console\Kernel::class )->bootstrap();

const PERMISSOES = [
    // Entrar e ver o próprio perfil
    'read.dashboard', 'manage.profile', 'nexopos.see.profile-widget',
    // Ver o cardápio no PDV (somente leitura)
    'nexopos.read.categories', 'nexopos.read.products', 'nexopos.read.products-units',
    // Vender: criar pedido, receber, consultar e ajustar pedidos em aberto
    'nexopos.create.orders', 'nexopos.read.orders', 'nexopos.update.orders', 'nexopos.make-payment.orders',
    'nexopos.pos.delete-order-product',
    // Clientes (nome, telefone e endereço da entrega)
    'nexopos.create.customers', 'nexopos.read.customers', 'nexopos.update.customers', 'nexopos.read.customers-groups',
    // Abrir/fechar o caixa
    'nexopos.read.registers', 'nexopos.use.registers',
    // Carrinho: observação (borda, meio a meio), tipo de pedido, tirar item, segurar pedido
    'nexopos.cart.comments', 'nexopos.cart.order-type', 'nexopos.cart.product-delete', 'nexopos.cart.hold',
];

// Ações que o atendente só faz com liberação do administrador (QR code no celular)
const SOB_LIBERACAO = [
    'nexopos.cart.discount', 'nexopos.cart.product-discount', 'nexopos.cart.product-price',
    'nexopos.cart.product-wholesale-price', 'nexopos.cart.void', 'nexopos.cart.coupons',
    'nexopos.cart.taxes', 'nexopos.cart.settings', 'nexopos.cart.products',
];

$role = Role::where( 'namespace', 'aladdin-atendente' )->first() ?? new Role;
$role->namespace = 'aladdin-atendente';
$role->name = 'Atendente Aladdin';
$role->description = 'Caixa/atendimento: vende, recebe e cadastra clientes. Desconto e cancelamento só com liberação do administrador.';
$role->locked = false;
$role->save();

RolePermission::where( 'role_id', $role->id )->delete();
$role->addPermissions( PERMISSOES );
printf( "Perfil \"%s\": %d permissões\n", $role->name, RolePermission::where( 'role_id', $role->id )->count() );

$faltando = array_diff( SOB_LIBERACAO, Permission::whereIn( 'namespace', SOB_LIBERACAO )->pluck( 'namespace' )->all() );
if ( $faltando ) {
    throw new RuntimeException( 'Permissões inexistentes: ' . implode( ', ', $faltando ) );
}
ns()->option->set( 'ns_pos_action_permission_enabled', 'yes' );
ns()->option->set( 'ns_pos_action_permission_restricted_features', SOB_LIBERACAO );
echo 'Liberação por QR code ligada para: ' . implode( ', ', SOB_LIBERACAO ) . "\n";

$user = User::where( 'username', 'caixa' )->first();
if ( $user ) {
    app( UsersService::class )->setUserRole( $user, [$role->id] );
    echo "Usuário \"caixa\" já existia: perfil reaplicado, senha mantida.\n";
    exit( 0 );
}

$alfabeto = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
$senha = '';
for ( $i = 0; $i < 12; $i++ ) {
    $senha .= $alfabeto[ random_int( 0, strlen( $alfabeto ) - 1 ) ];
}

// Mesmo caminho do instalador (SetupService) — setUser() exige ns_registration_role configurado.
$admin = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::ADMIN ) )->orderBy( 'id' )->firstOrFail();
$user = new User;
$user->username = 'caixa';
$user->email = 'caixa@aladdin.sintaxtec.com.br';
$user->password = Hash::make( $senha );
$user->author_id = $admin->id;
$user->active = true;
$user->save();
app( UsersService::class )->setUserRole( $user, [$role->id] );
app( UsersService::class )->createAttribute( $user );

$arquivo = dirname( __DIR__, 2 ) . '/.aladdin-caixa-senha';
file_put_contents( $arquivo, $senha . "\n" );
chmod( $arquivo, 0600 );
echo "Usuário \"caixa\" criado. Senha gravada em {$arquivo}\n";
