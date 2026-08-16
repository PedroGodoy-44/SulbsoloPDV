# Arquitetura — Sul Bsolo PDV

Última atualização: 16/08/2026

## Objetivo

Centralizar vendas e estoque da Sul Bsolo usando o NexoPOS como núcleo operacional, mantendo integrações externas desacopladas do core sempre que possível.

## Princípio central

O estoque interno do NexoPOS é a fonte de verdade nesta etapa do projeto.

Canais externos não devem alterar tabelas de estoque diretamente. Toda movimentação deve passar por serviços/regras de domínio e gerar histórico auditável.

## Componentes

```text
                        +------------------+
                        |   NexoPOS / PDV  |
                        |  estoque central |
                        +--------+---------+
                                 |
                                 | serviços/eventos
                                 v
                    +------------+-------------+
                    |    Integration Layer     |
                    | idempotência / filas /   |
                    | mapeamentos / logs       |
                    +---+----------+---------+-+
                        |          |         |
                        v          v         v
                 Mais Delivery  Mercado   WhatsApp
                               Livre
```

## NexoPOS

Responsável por:

- cadastro interno de produtos;
- SKU interno;
- unidades;
- estoque;
- movimentações;
- venda de balcão;
- cancelamento/estorno;
- usuários e permissões.

Evitar forks invasivos no core. Preferir services, módulos, listeners, jobs e classes de integração separadas.

## Integration Layer

Responsabilidades:

- mapear IDs internos e externos;
- sincronizar estoque/preço;
- receber e registrar pedidos externos;
- aplicar idempotência;
- retentar falhas transitórias;
- registrar logs de integração;
- respeitar separação entre staging e produção.

Não deve conter credenciais hardcoded.

## Identidade dos produtos

O SKU da Sul Bsolo é a identidade interna estável.

Exemplo:

```text
Product
id = 1
sku = SULBSOLO-0001

External mapping
channel = mais_delivery
external_id = idCardapio

External mapping
channel = mercado_livre
external_id = MLB...
seller_sku = SULBSOLO-0001
```

O nome do produto não deve ser usado como chave definitiva de integração.

## Mapeamentos externos

Preferir uma estrutura própria de vínculo entre produto e canal em vez de adicionar colunas específicas de cada marketplace diretamente na tabela principal de produtos.

Modelo conceitual:

```text
external_product_mappings
- id
- product_id
- channel
- external_id
- external_sku
- metadata
- last_synced_at
- created_at
- updated_at
```

A modelagem final deve ser validada contra as convenções existentes do NexoPOS antes da migration.

## Pedidos externos

Todo pedido recebido de canal externo precisa de chave idempotente.

Modelo conceitual:

```text
channel + external_order_id = único
```

Receber o mesmo evento duas vezes não pode gerar duas vendas nem duas baixas de estoque.

## Estoque

Movimentações esperadas:

- entrada de fornecedor;
- venda de balcão;
- pedido Mais Delivery;
- pedido WhatsApp;
- pedido Mercado Livre;
- cancelamento;
- devolução;
- perda/avaria;
- ajuste manual.

Cada alteração deve conservar origem, quantidade, data/hora e referência da operação quando aplicável.

## Filas

Sincronizações externas não devem bloquear a venda local.

Quando necessário, usar jobs/filas para:

- envio de estoque;
- atualização de preço;
- processamento de webhooks;
- retentativas;
- reconciliação periódica.

Falha no canal externo não deve apagar nem marcar como concluída uma movimentação local.

## Ambientes

As regras obrigatórias estão em `docs/ENVIRONMENTS.md`.

Staging e produção devem possuir bancos, credenciais, filas e configurações independentes.

## Decisões já tomadas

- NexoPOS é a base do PDV.
- O fluxo de estoque foi validado operacionalmente.
- Integrações externas permanecem desacopladas do core.
- Mais Delivery é o próximo canal a ser implementado.
- Mercado Livre e WhatsApp entram depois da estabilização do primeiro canal.
