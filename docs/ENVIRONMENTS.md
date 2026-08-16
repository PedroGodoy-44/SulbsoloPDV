# Ambientes — Sul Bsolo PDV

Última atualização: 16/08/2026

## Objetivo

Manter desenvolvimento/testes completamente separados da operação real da Sul Bsolo. Nenhuma credencial, banco, fila, webhook, token ou endpoint de produção pode ser reutilizado em testes por conveniência.

## Regra principal

Existem dois contextos operacionais distintos:

- **TESTE/STAGING**: ambiente descartável e seguro para desenvolvimento, testes de integração e validação.
- **PRODUÇÃO**: ambiente que atende a operação real da Sul Bsolo.

O código pode ser o mesmo, mas configuração, credenciais, dados e infraestrutura devem ser separados.

## Branches

- `sul-bsolo`: desenvolvimento e homologação do projeto.
- `master`: não usar como área de desenvolvimento diário. Só receber código validado e aprovado para release.

Nunca desenvolver diretamente na `master`.

## Configuração Laravel

### Teste / homologação

Use variáveis exclusivas para teste, por exemplo:

```env
APP_ENV=staging
APP_DEBUG=true
APP_URL=https://staging.exemplo

DB_DATABASE=sulbsolo_staging

MAIS_DELIVERY_SANDBOX=true
```

### Produção

Use variáveis exclusivas de produção:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://dominio-de-producao

DB_DATABASE=sulbsolo

MAIS_DELIVERY_SANDBOX=false
```

Os valores reais de usuário, senha, tokens e chaves nunca devem ser colocados em arquivos versionados.

## Banco de dados

Teste e produção não podem compartilhar o mesmo banco.

Recomendado:

- `sulbsolo_staging` para homologação;
- `sulbsolo` para produção.

Dados de teste devem ser sintéticos ou cópias anonimizadas. Não executar `migrate:fresh`, `db:wipe`, seeds destrutivos ou comandos equivalentes no banco de produção.

## Mais Delivery

A API Mais Delivery fornece contexto de sandbox e produção. A aplicação deve obrigatoriamente controlar isso por configuração.

- Teste: credenciais de teste + `sandBox=true`.
- Produção: credenciais de produção + `sandBox=false`.

Nunca selecionar sandbox/produção por valor hardcoded em código de domínio.

Antes de qualquer operação de escrita externa, o serviço deve conseguir informar em qual ambiente está executando.

## Mercado Livre

Quando a integração for implementada, credenciais, aplicações e recursos de teste/homologação devem ser separados da conta operacional sempre que a API permitir.

Nunca publicar, pausar, alterar preço ou estoque de anúncio real durante testes automatizados.

## WhatsApp

O número usado para desenvolvimento não deve ser o mesmo número que atende clientes em produção, salvo teste controlado e explicitamente autorizado.

Webhooks de teste e produção devem ter URLs e segredos distintos.

## Filas, cache e jobs

Redis, filas e jobs devem usar namespaces/prefixos diferentes entre ambientes.

Exemplo conceitual:

```text
staging:sulbsolo:...
production:sulbsolo:...
```

Um worker de staging nunca deve consumir fila de produção e vice-versa.

## Logs

Os logs precisam indicar claramente o ambiente.

Eventos mínimos de integração:

- ambiente;
- canal;
- operação;
- identificador interno;
- identificador externo quando existir;
- sucesso/erro;
- tentativa;
- timestamp.

Não registrar tokens, senhas, Authorization headers ou dados sensíveis desnecessários.

## Deploy

Fluxo recomendado:

```text
feature/correção
    ↓
sul-bsolo
    ↓
testes automatizados
    ↓
homologação/staging
    ↓
validação manual
    ↓
release
    ↓
master
    ↓
produção
```

Produção deve receber apenas commits/revisões já validados em staging.

## Regra para agentes e Codex

Antes de executar qualquer comando ou implementar integração, identificar o ambiente alvo.

Se houver dúvida entre teste e produção, assumir **TESTE** e não realizar ação destrutiva ou chamada externa de escrita até a configuração ser confirmada.

Nunca:

- inserir token de produção em testes;
- apontar testes para banco de produção;
- usar `sandBox=false` em testes da API Mais Delivery;
- executar comandos destrutivos em produção;
- alterar estoque real para validar código;
- versionar `.env`, tokens, senhas ou chaves privadas.
