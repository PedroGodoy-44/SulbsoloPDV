# Roadmap — Sul Bsolo PDV

Última atualização: 16/08/2026

## Estado por fase

### Fase 0 — Levantamento
Status: concluída.

### Fase 1 — Núcleo de estoque
Status: concluída.

O fluxo de estoque foi validado operacionalmente. O importador de produtos/estoque já existe na branch `sul-bsolo`.

### Fase 2 — PDV operacional
Status: em estabilização.

Pendências antes de considerar release:

- revisar configurações brasileiras;
- confirmar formas de pagamento e caixa;
- validar cancelamento/estorno e histórico em staging;
- revisar segurança de produção;
- garantir backup/recuperação.

### Fase 3 — Mais Delivery
Status: próxima fase.

Ordem:

1. separar configuração staging/produção;
2. criar client da API;
3. listar produtos;
4. persistir mapeamento `product_id ↔ idCardapio`;
5. sincronizar estoque em staging;
6. adicionar logs/retry/reconciliação;
7. validar produção controlada;
8. iniciar pedidos.

### Fase 4 — WhatsApp
Status: não iniciada.

Só iniciar após catálogo/estoque/integração principal estarem estáveis.

### Fase 5 — Mercado Livre
Status: não iniciada.

Implementar como canal independente sobre o mesmo estoque central e mapeamento de SKU.

### Fase 6 — Dashboard consolidado
Status: não iniciada.

Depende de eventos confiáveis dos canais.

### Fase 7 — Auditoria e estabilização
Status: contínua.

Inclui backup, logs, alertas, segurança, testes de recuperação e treinamento.

## Regra de promoção entre ambientes

Nenhuma fase externa deve ir diretamente de código local para produção.

Fluxo mínimo:

```text
sul-bsolo
  ↓
testes automatizados
  ↓
staging
  ↓
validação funcional
  ↓
release/master
  ↓
produção
```

## Critério para iniciar Mais Delivery em produção

- client testado em sandbox;
- mapeamentos persistidos;
- sincronização de estoque idempotente/repetível;
- logs sem segredos;
- retentativas controladas;
- banco de staging separado;
- credenciais de produção fora do Git;
- procedimento de rollback/reconciliação definido.
