# Sul Bsolo PDV — Status do Projeto

Última atualização: 13/08/2026

## Objetivo

Construir o sistema de PDV e estoque da Sul Bsolo utilizando o NexoPOS como base.

O sistema deverá futuramente centralizar vendas e estoque provenientes de:

NexoPOS / balcão
Mais Delivery
Mercado Livre
WhatsApp

A integração multicanal ainda não foi iniciada.

---

## Base utilizada

Projeto base:

https://github.com/Blair2004/NexoPOS

O NexoPOS foi escolhido por já fornecer:

PDV
cadastro de produtos
estoque
clientes
fornecedores
pedidos
caixa
relatórios
usuários
permissões

A estratégia atual é utilizar o NexoPOS como base do PDV e desenvolver as integrações externas separadamente.

---

## Ambiente de desenvolvimento

Sistema operacional:

Arch Linux x86_64

Diretório do projeto:

/home/pedro/projetos/sul-bsolo-pdv

Versões utilizadas no primeiro setup:

PHP 8.5.9
Composer 2.10.2
Node.js 26.5.0
npm 12.0.1
Docker 29.6.2
MySQL 8.4

Observação:

O NexoPOS declara Node.js 24.x como versão esperada.

O build com Node.js 26.5.0 funcionou, porém o ambiente deverá ser ajustado posteriormente para Node 24.

---

## PHP

Foram instalados:

php
composer
php-gd

As seguintes extensões estão habilitadas:

gd
iconv
intl
mysqli
pdo_mysql

Arquivo de configuração:

/etc/php/php.ini

---

## Banco de dados

O MySQL está sendo executado através de Docker.

Container:

sul-bsolo-mysql

Imagem:

mysql:8.4

Porta:

3306

Banco:

nexopos

As credenciais ficam exclusivamente no arquivo .env local.

NÃO adicionar senhas neste repositório.

O teste:

mysqladmin ping

retornou:

mysqld is alive

---

## Configuração Laravel

O arquivo .env foi criado a partir de:

.env.example

Configuração utilizada:

APP_NAME="Sul Bsolo PDV"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nexopos

Usuário e senha não são documentados no Git.

---

## Composer

O comando:

composer install

foi executado com sucesso.

Foram instaladas 167 dependências.

O autoload foi criado:

vendor/autoload.php

Também foram executados corretamente:

Laravel package discovery
APP_KEY generation
NexoPOS translation symlink
NexoPOS module symlink

---

## Frontend

Foram executados:

npm install
npm run build

O build Vite terminou corretamente.

Foram transformados aproximadamente 2687 módulos.

Existem avisos do npm referentes a vulnerabilidades em dependências.

Não foi executado:

npm audit fix

Isso foi intencional para evitar alterações automáticas nas dependências antes de estabilizar o projeto.

---

## NexoPOS

O servidor Laravel foi iniciado com:

php artisan serve --host=127.0.0.1 --port=8000

URL local:

http://127.0.0.1:8000

O instalador do NexoPOS foi concluído.

O painel administrativo foi aberto corretamente.

Situação:

NexoPOS operacional.

---

## Estado atual da interface

O painel está funcionando.

O idioma já possui elementos em português.

A moeda ainda aparece como USD.

Ainda precisa configurar:

BRL / R$
timezone America/Sao_Paulo
dados da Sul Bsolo
formas de pagamento
caixa
categorias
produtos

---

## Próximo teste

Cadastrar poucos produtos de teste.

Exemplo:

Heineken Long Neck
Coca-Cola 2L
Gelo 5kg

Depois:

dar entrada no estoque
abrir o PDV
realizar venda
confirmar baixa automática de estoque
cancelar venda
confirmar estorno de estoque

Somente depois desses testes será iniciada a integração externa.

---

## Arquitetura prevista

Fluxo conceitual:

NexoPOS
   |
   | eventos/API
   v
Integration Service
   |
   +-- Mais Delivery
   |
   +-- Mercado Livre
   |
   +-- WhatsApp

As integrações não devem ficar fortemente acopladas ao código interno do NexoPOS.

A definição final de qual componente será a fonte central de estoque ainda será tomada após os testes do modelo de estoque do NexoPOS.

---

## Mais Delivery

A integração utilizará a API pública do Mais Delivery.

Ainda não implementada.

Será necessário mapear:

SKU interno
idCardapio Mais Delivery
estoque
preço
situação do produto
pedidos externos

Pedidos externos deverão possuir mecanismo de idempotência para evitar pedidos duplicados.

---

## Mercado Livre

Integração ainda não implementada.

Será tratada como outro canal do Integration Service.

---

## WhatsApp

Integração ainda não implementada.

O bot deverá consultar o estoque central antes de informar disponibilidade ou registrar pedidos.

---

## Segurança

Nunca versionar:

.env
tokens
senhas
Access Token Mais Delivery
credenciais Mercado Livre
credenciais WhatsApp
chaves privadas

Credenciais deverão ficar em variáveis de ambiente ou solução equivalente.

---

## Licença NexoPOS

Existe uma inconsistência no projeto upstream:

O arquivo LICENSE contém GPLv3.

O composer.json declara MIT.

Até que isso seja esclarecido, considerar o core NexoPOS como GPLv3.

Nossa lógica comercial e integrações deverão permanecer desacopladas do core sempre que possível.

---

## Pendências técnicas conhecidas

Node.js atual é 26.5.0 enquanto o projeto declara Node 24.x.

Existem alertas npm de dependências vulneráveis.

O container MySQL atual ainda não utiliza volume Docker nomeado.

O ambiente atual é desenvolvimento local.

APP_DEBUG está habilitado e deverá ser desativado em produção.

O banco ainda usa configuração simples de desenvolvimento.

---

## Último estado confirmado

NexoPOS instalado.

Banco conectado.

Frontend compilado.

Dashboard acessível.

Setup concluído.

Primeira etapa encerrada com sucesso.

---

## Próxima etapa

Configuração brasileira do NexoPOS e validação completa do fluxo:

produto -> estoque -> venda -> baixa de estoque -> cancelamento -> estorno.

Depois disso:

analisar internamente models, migrations, services, events e API do NexoPOS para iniciar a integração multicanal.
