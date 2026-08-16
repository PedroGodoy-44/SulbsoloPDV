# Contexto para Codex — Sul Bsolo PDV

Última atualização: 16/08/2026

## Leia primeiro

Ao iniciar uma tarefa neste repositório, leia nesta ordem:

1. `AGENTS.md`
2. `docs/CODEX_CONTEXT.md`
3. `docs/PROJECT_STATUS.md`
4. `docs/ENVIRONMENTS.md`
5. `docs/ARCHITECTURE.md`
6. `docs/STOCK_MODEL.md`
7. `docs/ROADMAP.md`
8. `docs/MAIS_DELIVERY.md` quando a tarefa envolver Mais Delivery.

## Projeto

Este repositório é a customização do NexoPOS utilizada como PDV e núcleo de estoque da Sul Bsolo.

Branch de trabalho atual: `sul-bsolo`.

A `master` não é branch de desenvolvimento diário e não deve receber código não homologado.

## Estado atual

- NexoPOS instalado e operacional.
- Importador de produtos/estoque criado.
- Estoque central validado operacionalmente.
- Integração multicanal ainda não implementada no código.
- Próxima integração: Mais Delivery.
- WhatsApp e Mercado Livre vêm depois da estabilização do primeiro canal.

## Decisões arquiteturais

- NexoPOS é a fonte central de estoque nesta fase.
- SKU interno é a identidade estável do produto.
- IDs externos pertencem a tabelas/estruturas de mapeamento.
- Integrações externas devem permanecer desacopladas do core do NexoPOS.
- Pedidos externos exigem idempotência.
- Falha de sincronização externa não pode apagar ou invalidar uma movimentação local confirmada.
- Nunca escrever diretamente em tabelas de estoque se existir service/regra de domínio do NexoPOS apropriada.

## Separação obrigatória de ambientes

Staging/teste e produção são ambientes distintos.

Nunca compartilhar entre eles:

- banco de dados;
- token;
- Basic Auth;
- Access Token;
- Redis/fila;
- webhook secret;
- endpoint de callback;
- número/conta de teste quando isso puder afetar clientes reais.

Se a tarefa não disser explicitamente que é produção, tratar como staging/teste.

Nenhuma ação destrutiva ou escrita em API externa de produção deve ser executada sem confirmação clara do ambiente.

## Mais Delivery

Primeiro implementar leitura/mapeamento/sincronização de estoque em sandbox.

Ordem esperada:

```text
configuração
→ client HTTP
→ listar produtos
→ mapear product_id/idCardapio
→ sincronizar estoque
→ logs/retry
→ reconciliação
→ produção controlada
→ pedidos
```

Produção só depois de sandbox/homologação validada.

## Credenciais

Nunca versionar:

- `.env`;
- tokens;
- senhas;
- chaves privadas;
- Authorization headers;
- credenciais Mais Delivery;
- credenciais Mercado Livre;
- credenciais WhatsApp.

Usar variáveis de ambiente ou secret store.

## Mudanças no core

Antes de alterar o core do NexoPOS, verificar se é possível resolver com:

- módulo;
- service;
- listener/event;
- job;
- tabela de integração;
- adapter/client externo.

Prefira a alternativa menos acoplada.

## Testes

Toda funcionalidade nova de integração deve ser testada em staging e, quando aplicável, coberta por testes automatizados.

Mocks/fakes devem ser usados para chamadas externas nos testes automatizados. Testes não podem consumir estoque real nem alterar dados reais de clientes.

## Antes de encerrar uma tarefa

Verifique:

- ambiente alvo;
- testes executados;
- impacto em estoque;
- idempotência;
- logs sem segredos;
- migrations reversíveis;
- necessidade de atualização em `docs/PROJECT_STATUS.md`.
