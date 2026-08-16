# Integração Mais Delivery — Sul Bsolo PDV

Última atualização: 16/08/2026

## Objetivo da primeira etapa

Integrar catálogo e estoque do NexoPOS ao Mais Delivery sem acoplar regras da API externa ao core do PDV.

Pedidos entram depois que sincronização de produto/estoque estiver estável.

## Ambiente

Respeitar obrigatoriamente `docs/ENVIRONMENTS.md`.

- staging/testes: credenciais de teste e `sandBox=true`;
- produção: credenciais de produção e `sandBox=false`.

Nunca deixar o ambiente hardcoded dentro dos services.

## Autenticação

A API pública v2 usa:

- header `Accesstoken`;
- header `Authorization: Basic ...`;
- `Content-Type: application/json`.

Credenciais devem existir apenas em variáveis de ambiente/secret store.

## Payload base

Operações usam um endpoint único e o corpo identifica a ação por `nrOperacao`.

Campos base do projeto:

```json
{
  "nrOperacao": 5,
  "sandBox": true,
  "idEmpresaIntegrada": 0,
  "idOrigem": 11,
  "idRestaurante": 0
}
```

`idOrigem` permanece 11.

## Operações relevantes

Primeira fase:

- `5` — listar produtos;
- `6` — alterar estoque;
- `9` — cadastrar produtos;
- `10` — ativar/desativar produto;
- `11` — alterar valor.

Fase posterior de pedidos:

- `2` — listar pedidos por restaurante;
- `3` — alterar situação;
- `4` — lançar pedido;
- `7` — listar situações;
- `8` — formas de pagamento;
- `12` — detalhes de pedido;
- `14` — pedidos por marketplace.

## Limite de lote

Operações em lote possuem limite de até 500 itens conforme a documentação disponível do Mais Delivery.

Implementações devem dividir lotes maiores e registrar resultado por lote.

## Valores monetários

A API usa valores monetários como string no formato brasileiro, por exemplo:

```text
"10,00"
```

Não enviar float diretamente para campos como `vlItem`.

## Mapeamento de produto

O identificador externo necessário para atualizar estoque/preço/status é `idCardapio`.

Não armazenar isso como identidade principal do produto.

Modelo:

```text
NexoPOS Product
product_id = 1
sku = SULBSOLO-0001

Mapping
channel = mais_delivery
external_id = <idCardapio>
```

## Fluxo inicial de sincronização

```text
1. listar produtos locais
2. listar produtos Mais Delivery (nrOperacao 5)
3. parear produto local ↔ idCardapio
4. persistir mapeamento
5. comparar estoque
6. enviar saldo do NexoPOS (nrOperacao 6)
7. registrar resultado
```

Não usar nome como vínculo definitivo. O nome pode auxiliar no primeiro pareamento manual, mas o vínculo final precisa ser persistido por IDs/SKU.

## Atualização de estoque

A fonte central é o NexoPOS.

Exemplo conceitual de saída:

```json
{
  "nrOperacao": 6,
  "sandBox": true,
  "idEmpresaIntegrada": 0,
  "idOrigem": 11,
  "idRestaurante": 0,
  "produtos": [
    {
      "idCardapio": 2322865,
      "quantidade": "6"
    }
  ]
}
```

Em staging, sempre usar IDs e credenciais de teste.

## Idempotência de pedidos

Quando a integração de pedidos começar, `channel + external_order_id` deve ser único localmente.

Reprocessar um pedido/evento não pode criar uma segunda venda ou segunda baixa de estoque.

## Retentativas

Falhas HTTP/transitórias devem ser retentáveis por job/fila com backoff.

Erros de validação ou autenticação devem ser registrados e não repetidos indefinidamente.

## Logs

Registrar no mínimo:

- ambiente;
- `nrOperacao`;
- produto/pedido interno;
- identificador externo;
- status HTTP quando disponível;
- resultado;
- tentativa;
- timestamp.

Nunca registrar `Accesstoken`, Basic Auth ou headers sensíveis.

## Próxima implementação

A ordem recomendada é:

1. configuração de credenciais/ambiente;
2. client HTTP isolado;
3. operação 5 (leitura);
4. tabela/model de mapeamento;
5. operação 6 (estoque) em staging;
6. logs e retentativas;
7. teste de reconciliação;
8. somente então produção controlada.
