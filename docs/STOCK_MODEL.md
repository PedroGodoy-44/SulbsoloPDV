# Modelo de Estoque — Sul Bsolo PDV

Última atualização: 16/08/2026

## Fonte de verdade

Nesta etapa do projeto, o estoque do NexoPOS é a fonte central de verdade.

Canais externos recebem sincronizações a partir desse estado e pedidos externos devem retornar ao núcleo como movimentações auditáveis.

## Identidade do produto

Cada produto deve possuir um SKU interno estável.

Padrão atual de migração:

```text
SULBSOLO-0001
SULBSOLO-0002
...
```

Quando existir `seller_sku` previamente definido e validado, ele pode ser preservado conforme a regra do importador atual.

## Importador existente

Comando:

```bash
php artisan sulbsolo:import-products
```

Sem `--execute`, o comando deve operar em dry-run.

Para efetivar:

```bash
php artisan sulbsolo:import-products --execute
```

O importador atual:

- detecta produto existente por SKU;
- identifica estoque desconhecido;
- identifica divergência entre estoque legado e apurado;
- identifica produto sem preço;
- cria produto usando os services do NexoPOS;
- registra estoque inicial por movimentação;
- executa gravações em transação.

## Arquivo de migração

Caminho esperado atualmente:

```text
storage/app/imports/sulbsolo_produtos_migracao_multicanal.json
```

Dados operacionais não precisam ser versionados. Se o arquivo permanecer fora do Git, o procedimento de provisionamento deve indicar como disponibilizá-lo com segurança.

## Movimentações

Estoque não deve ser tratado apenas como um número final. Alterações precisam ser rastreáveis.

Origens esperadas:

```text
entrada_fornecedor
venda_balcao
mais_delivery
whatsapp
mercado_livre
cancelamento
devolucao
perda_avaria
ajuste_manual
```

## Fluxo validado

O mecanismo de estoque do PDV foi validado operacionalmente em agosto de 2026.

Antes de uma release de integração, repetir em staging o cenário mínimo:

```text
estoque inicial
    ↓
venda de 1 unidade
    ↓
baixa de estoque
    ↓
cancelamento/estorno
    ↓
reposição de estoque
    ↓
conferência do histórico
```

## Concorrência

Quando mais de um canal estiver ativo, duas vendas podem disputar a última unidade.

A implementação deve privilegiar operação transacional e validação do estoque imediatamente antes da confirmação.

Nunca confiar apenas em um valor de estoque lido vários segundos/minutos antes.

## Sincronização externa

A regra inicial recomendada é:

```text
NexoPOS altera estoque
       ↓
movimentação é persistida
       ↓
evento/job de integração
       ↓
canal externo recebe novo saldo
       ↓
resultado fica registrado em log
```

Se a chamada externa falhar, a movimentação local continua válida e deve existir mecanismo de retentativa/reconciliação.

## Reconciliação

Além de eventos em tempo real, implementar posteriormente um processo periódico que compare:

- saldo NexoPOS;
- saldo Mais Delivery;
- saldo Mercado Livre quando integrado.

Divergências devem ser registradas e corrigidas pela fonte central, nunca silenciosamente no sentido inverso sem regra explícita.

## Estoque desconhecido

Produtos sem estoque confiável não devem receber valor inventado.

Devem ser marcados para revisão operacional antes de ativação em canais externos.

## Produtos sem preço

Produtos sem preço não devem ser publicados/ativados em canais de venda até revisão.

## Regra para testes

Testes automatizados e homologação não podem alterar estoque real da loja.

Use banco e credenciais de staging conforme `docs/ENVIRONMENTS.md`.
