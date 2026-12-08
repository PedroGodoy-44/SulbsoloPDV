<?php

/**
 * Cardápio da Pizzaria Aladdin (fonte: Mais Delivery, 12/2026). Só itens ativos.
 *
 * 'unidades' => grupo de unidades usado no PDV:
 *   - Unidade: item comum
 *   - Pizza:   o caixa escolhe Pequena (4 fatias), Média (6) ou Grande (8) — mesmo preço
 *   - Suco:    500 ml ou 1 litro, cada um com seu preço
 */

$pizzas = [
    ['4 Queijos', 'Muçarela, catupiry, provolone e parmesão', 78],
    ['5 Queijos', 'Muçarela, catupiry, provolone, parmesão e gorgonzola', 80],
    ['6 Queijos', 'Muçarela, catupiry, cheddar, provolone, parmesão e gorgonzola', 82],
    ['Americana', 'Calabresa, ovos, cebola, muçarela e catupiry', 77],
    ['Atum', 'Atum, cebola e muçarela', 76],
    ['Bacon', 'Muçarela, tomate e bacon', 72],
    ['Banana', 'Banana, canela em pó e leite condensado', 76],
    ['Bauru', 'Presunto, muçarela e tomate', 72],
    ['Beijinho', 'Brigadeiro de coco e coco ralado em flocos', 76],
    ['Brigadeiro', 'Brigadeiro cremoso e granulado', 76],
    ['Brócolis', 'Brócolis, muçarela, bacon e alho frito', 76],
    ['Caipira', 'Frango, milho, catupiry e bacon', 76],
    ['Calabresa Acebolada', 'Calabresa e cebola', 72],
    ['Calabresa e Queijo', 'Calabresa, muçarela e cebola', 72],
    ['Canadense', 'Lombo canadense, palmito, muçarela e bacon', 76],
    ['Carijó', 'Frango, palmito, milho, ervilha, muçarela e bacon', 76],
    ['Champignon', 'Muçarela, champignon e bacon', 77],
    ['Columbina', 'Lombo canadense, catupiry, ovos, palmito e bacon', 76],
    ['Confete', 'Brigadeiro cremoso e confete', 76],
    ['Du Chef', 'Frango, presunto, ovo, muçarela e cheddar', 77],
    ['Francesa', 'Muçarela, tomate, parmesão, calabresa e cebola', 76],
    ['Frango', 'Frango e muçarela', 72],
    ['Frango Cheddar', 'Frango, muçarela e cheddar', 76],
    ['Frango com Catupiry', 'Frango e catupiry', 72],
    ['Lombo', 'Lombo canadense e muçarela', 72],
    ['Marguerita', 'Muçarela, tomate e manjericão', 72],
    ['Milho', 'Milho e muçarela', 72],
    ['Mista', 'Presunto, calabresa, cebola, muçarela e cheddar', 77],
    ['Moda da Casa', 'Presunto, salame, muçarela, milho e palmito', 78],
    ['Mussarela', 'Muçarela e tomate', 72],
    ['Namorados', 'Muçarela, catupiry e palmito', 75],
    ['Nanarela', 'Muçarela, banana, canela em pó e leite condensado', 79],
    ['Napolitana', 'Muçarela, tomate e parmesão', 75],
    ['Palmito', 'Muçarela e palmito', 72],
    ['Portuguesa', 'Presunto, palmito, ervilha, ovos, cebola e muçarela', 76],
    ['Prestígio', 'Chocolate cremoso e coco ralado', 76],
    ['Presunto', 'Presunto, palmito, catupiry, muçarela e bacon', 77],
    ['Romeu e Julieta', 'Goiabada cremosa e muçarela', 76],
    ['Salame', 'Salame, muçarela e catupiry', 79],
    ['Sensação', 'Brigadeiro cremoso, granulado e morangos', 82],
    ['Siciliana', 'Lombo canadense, provolone, muçarela e tomate', 76],
    ['Vegetariana', 'Palmito, champignon, muçarela, milho e alho frito', 77],
];

$salgadas = ['Atum com Catupiry', 'Carne e Queijo', 'Calabresa com Catupiry', 'Calabresa com Cebola',
    'Calabresa com Muçarela', 'Frango com Catupiry', 'Frango com Cheddar', 'Frango com Muçarela',
    '4 Queijos', 'Atum com Muçarela', 'Bacon', 'Cheddar', 'Queijo', 'Bauru', 'Alho', 'Palmito', 'Milho',
    'Carne', 'Carne com Catupiry', 'Carne com Cheddar', 'Brócolis', 'Brócolis com Bacon',
    'Presunto com Catupiry', 'Calabresa com Cheddar'];

$doces = ['Brigadeiro', 'Prestígio', 'Confete', 'Ninho com Nutella', 'Chocolate com Morango',
    'Sonho de Valsa', 'Kit Kat', 'Ninho com Oreo', 'Romeu e Julieta', 'Ninho com Morango',
    'Beijinho', 'Ouro Branco'];

$catalogo = [];

foreach ( $pizzas as [$nome, $descricao, $preco] ) {
    $catalogo[] = ['categoria' => 'Pizzas', 'nome' => 'Pizza ' . $nome, 'descricao' => $descricao,
        'unidades' => 'Pizza', 'precos' => ['Pequena' => $preco, 'Média' => $preco, 'Grande' => $preco]];
}
foreach ( $salgadas as $nome ) {
    $catalogo[] = ['categoria' => 'Esfirras Salgadas', 'nome' => 'Esfirra ' . $nome, 'unidades' => 'Unidade', 'precos' => ['Unidade' => 9.00]];
}
foreach ( $doces as $nome ) {
    $catalogo[] = ['categoria' => 'Esfirras Doces', 'nome' => 'Esfirra ' . $nome, 'unidades' => 'Unidade', 'precos' => ['Unidade' => 9.50]];
}
foreach ( ['Abacaxi com Hortelã', 'Abacaxi', 'Maracujá', 'Morango'] as $nome ) {
    $catalogo[] = ['categoria' => 'Sucos', 'nome' => 'Suco de ' . $nome, 'unidades' => 'Suco', 'precos' => ['500 ml' => 12.00, '1 Litro' => 20.00]];
}
foreach ( [
    ['Coca-Cola Lata', 7.00], ['Coca-Cola 600ml', 10.00], ['Fanta Laranja 600ml', 10.00],
    ['Guaraná Antarctica 600ml', 10.00], ['Coca-Cola 2 Litros', 15.00], ['Fanta Laranja 2 Litros', 15.00],
    ['Guaraná Antarctica 2 Litros', 15.00], ['Água sem Gás', 4.00], ['Água com Gás', 4.50],
] as [$nome, $preco] ) {
    $catalogo[] = ['categoria' => 'Bebidas', 'nome' => $nome, 'unidades' => 'Unidade', 'precos' => ['Unidade' => $preco]];
}

return [
    'categorias' => ['Pizzas', 'Esfirras Salgadas', 'Esfirras Doces', 'Sucos', 'Bebidas'],
    'grupos' => [
        'Pizza' => ['Pequena' => 'Pequena (4 fatias)', 'Média' => 'Média (6 fatias)', 'Grande' => 'Grande (8 fatias)'],
        'Suco' => ['500 ml' => '500 ml', '1 Litro' => '1 Litro'],
        'Unidade' => ['Unidade' => 'Unidade'],
    ],
    'produtos' => $catalogo,
];
