# Sul Bsolo PDV — Status do Projeto

Última atualização: 16/08/2026

## Objetivo

Construir o PDV e o núcleo central de estoque da Sul Bsolo sobre o NexoPOS e, em seguida, integrar os canais externos:

- balcão / NexoPOS;
- Mais Delivery;
- Mercado Livre;
- WhatsApp.

## Branch de trabalho

Branch ativa do projeto: `sul-bsolo`.

A `master` deve ser tratada como branch de release. Desenvolvimento diário e homologação não devem ocorrer diretamente nela.

## Estado atual

### NexoPOS

- instalado;
- dashboard acessível;
- banco conectado;
- frontend compilado;
- ambiente funcional na VPS;
- timezone configurado para `America/Sao_Paulo` na VPS;
- fluxo de estoque validado operacionalmente.

### Estoque

O núcleo de estoque foi validado e pode ser considerado concluído para avançar à próxima fase.

Existe um importador específico do projeto:

```bash
php artisan sulbsolo:import-products
```

Sem `--execute`, opera em dry-run.

Para efetivar:

```bash
php artisan sulbsolo:import-products --execute
```

O importador atual trabalha com SKU, estoque inicial, divergências, produto sem preço, unidade e histórico de movimentação usando os services do NexoPOS.

### Integrações externas

Ainda não implementadas no código.

Próxima integração: **Mais Delivery**.

Mercado Livre e WhatsApp serão implementados depois da estabilização do primeiro canal.

## Arquitetura definida

O NexoPOS é a fonte central de estoque nesta fase.

Fluxo conceitual:

```text
NexoPOS / estoque central
        |
        v
Integration Layer
   |      |      |
   v      v      v
Mais   Mercado  WhatsApp
Delivery Livre
```

Integrações externas devem permanecer desacopladas do core sempre que possível.

SKU interno é a identidade estável do produto. IDs externos, como `idCardapio` do Mais Delivery, devem ser persistidos em estruturas de mapeamento.

## Separação de ambientes

A partir desta fase, teste/staging e produção devem permanecer estritamente separados.

Regras completas: `docs/ENVIRONMENTS.md`.

Resumo:

- bancos separados;
- credenciais separadas;
- filas/cache separados;
- webhooks separados;
- testes nunca escrevem em dados reais;
- produção usa `APP_DEBUG=false`;
- Mais Delivery em testes usa sandbox;
- credenciais nunca são versionadas.

## Mais Delivery — próxima fase

A implementação deve seguir esta ordem:

1. configuração por ambiente;
2. client HTTP isolado;
3. listagem de produtos;
4. mapeamento `product_id ↔ idCardapio`;
5. sincronização de estoque em sandbox/staging;
6. logs e retentativas;
7. reconciliação;
8. produção controlada;
9. pedidos externos.

Documentação interna: `docs/MAIS_DELIVERY.md`.

## Segurança

Nunca versionar:

- `.env`;
- tokens;
- senhas;
- Access Token Mais Delivery;
- Basic Auth;
- credenciais Mercado Livre;
- credenciais WhatsApp;
- chaves privadas.

## Documentos de contexto

Para continuar o projeto, ler:

- `docs/CODEX_CONTEXT.md`;
- `docs/ENVIRONMENTS.md`;
- `docs/ARCHITECTURE.md`;
- `docs/STOCK_MODEL.md`;
- `docs/ROADMAP.md`;
- `docs/MAIS_DELIVERY.md`.

O `AGENTS.md` da raiz aponta para esses documentos para que agentes/Codex recebam o contexto do projeto antes de editar código.

## Próximo passo técnico

Iniciar a Fase 3 em staging: preparar configuração do Mais Delivery e implementar primeiro uma operação somente de leitura para listar produtos. Nenhuma escrita em produção deve ocorrer nesta etapa.
