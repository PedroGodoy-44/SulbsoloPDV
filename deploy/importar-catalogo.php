<?php

/**
 * Importa o cardápio de catalogo-aladdin.php no NexoPOS.
 *
 *   cd /var/www/aladdin && sudo -u www-data php deploy/importar-catalogo.php
 *
 * Usa o mesmo controller da tela "Novo produto", então os produtos ficam
 * idênticos aos cadastrados à mão. Pode rodar de novo: pula o que já existe.
 */

use App\Http\Controllers\Dashboard\ProductsController;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Unit;
use App\Models\UnitGroup;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make( Illuminate\Contracts\Console\Kernel::class )->bootstrap();

$dados = require __DIR__ . '/catalogo-aladdin.php';

$admin = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::ADMIN ) )->orderBy( 'id' )->firstOrFail();
Auth::login( $admin );
echo "Importando como: {$admin->username}\n";

$categorias = [];
foreach ( $dados['categorias'] as $posicao => $nome ) {
    $categorias[ $nome ] = ProductCategory::firstOrCreate(
        ['name' => $nome, 'parent_id' => 0],
        ['author_id' => $admin->id, 'displays_on_pos' => true, 'position' => $posicao, 'uuid' => Str::uuid()]
    );
}

$unidades = [];
foreach ( $dados['grupos'] as $grupoNome => $lista ) {
    $grupo = UnitGroup::firstOrCreate( ['name' => $grupoNome], ['author_id' => $admin->id, 'uuid' => Str::uuid()] );
    $base = true;
    foreach ( $lista as $chave => $rotulo ) {
        $unidades[ $grupoNome ][ $chave ] = Unit::firstOrCreate(
            ['identifier' => Str::slug( $grupoNome . '-' . $chave )],
            ['name' => $rotulo, 'group_id' => $grupo->id, 'value' => 1, 'base_unit' => $base,
                'author_id' => $admin->id, 'uuid' => Str::uuid()]
        );
        $base = false;
    }
    $grupos[ $grupoNome ] = $grupo;
}

$controller = app( ProductsController::class );
$criados = $pulados = 0;
$erros = [];

foreach ( $dados['produtos'] as $i => $p ) {
    $categoria = $categorias[ $p['categoria'] ];

    if ( Product::where( 'name', $p['nome'] )->where( 'category_id', $categoria->id )->exists() ) {
        $pulados++;
        continue;
    }

    $sku = 'ALD-' . str_pad( (string) ( $i + 1 ), 3, '0', STR_PAD_LEFT );
    $form = [
        'name' => $p['nome'],
        'variations' => [[
            '$primary' => true,
            'expiracy' => ['expires' => 0, 'on_expiration' => 'prevent_sales'],
            'identification' => [
                'barcode' => $sku,
                'barcode_type' => 'code128',
                'searchable' => true,
                'category_id' => $categoria->id,
                'description' => $p['descricao'] ?? '',
                'product_type' => 'product',
                'type' => Product::TYPE_DEMATERIALIZED,
                'sku' => $sku,
                'status' => 'available',
                'stock_management' => 'disabled',
            ],
            'images' => [],
            'taxes' => ['tax_group_id' => null, 'tax_type' => 'inclusive'],
            'units' => [
                'selling_group' => collect( $p['precos'] )->map( fn( $preco, $chave ) => [
                    'sale_price_edit' => $preco,
                    'wholesale_price_edit' => $preco,
                    'unit_id' => $unidades[ $p['unidades'] ][ $chave ]->id,
                    'visible' => true,
                ] )->values()->all(),
                'unit_group' => $grupos[ $p['unidades'] ]->id,
            ],
        ]],
    ];

    try {
        $controller->saveProduct( Request::create( '/api/products', 'POST', $form ) );
        $criados++;
    } catch ( Throwable $e ) {
        $erros[] = "{$p['nome']}: " . $e->getMessage();
    }
}

echo "Criados: {$criados} | já existiam: {$pulados} | erros: " . count( $erros ) . "\n";
foreach ( $erros as $erro ) {
    echo "  ERRO {$erro}\n";
}
foreach ( $categorias as $nome => $categoria ) {
    echo sprintf( "  %-18s %d produtos\n", $nome, Product::where( 'category_id', $categoria->id )->count() );
}
exit( $erros ? 1 : 0 );
