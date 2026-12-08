# Deploy — PDV Pizzaria Aladdin

Tudo roda **na VM** (Ubuntu 24.04), nunca no PC de desenvolvimento.

| Arquivo | Para quê |
|---|---|
| `instalar-servidor.sh` | Instalação completa sem Docker: pacotes, MariaDB, swap, ajuste p/ 2 GB, clone, `.env`, nginx, fila, cron, backup, HTTPS |
| `atualizar.sh` | Publica a versão nova do branch `pizzaria-aladdin` (faz backup antes) |
| `backup-aladdin.sh` | Backup diário 03:00 — banco + `storage/app` + `.env`, 14 dias, cópia no Google Drive via rclone |
| `testar-restauracao.sh` | Restaura o último backup num banco temporário e confere |
| `nginx-aladdin.conf` | Modelo do site no nginx |
| `aladdin-fila.service` | Worker da fila (systemd) — necessário para a NFC-e |

## Primeira instalação

1. Crie a VM (Oracle Free ARM Ampere, Ubuntu 24.04). No painel da Oracle, libere as
   portas **80 e 443** na Security List da VCN (o script cuida do firewall de dentro da VM).
2. Se tiver domínio, aponte um registro A (ex.: `aladdin.seudominio`) para o IP da VM.
3. Copie o script do seu PC para a VM (o repo é privado, então não dá para baixar direto) e rode lá:
   ```bash
   scp deploy/instalar-servidor.sh ubuntu@IP:
   ssh ubuntu@IP
   sudo bash instalar-servidor.sh aladdin.seudominio   # ou sem argumento para testar por IP
   ```
4. O script mostra uma chave pública: cadastre em
   GitHub → SulbsoloPDV → Settings → Deploy keys (somente leitura) e aperte Enter.
5. Abra a URL e conclua o instalador web do NexoPOS. A senha do banco fica em
   `/root/.aladdin-db-senha`.
6. `cd /var/www/aladdin && sudo -u www-data php artisan config:cache`

## Backup fora da VM

```bash
sudo rclone config        # novo remoto "gdrive" (Google Drive), modo headless
sudo backup-aladdin.sh    # deve terminar com "OK ... cópia em gdrive:backups-aladdin"
sudo bash /var/www/aladdin/deploy/testar-restauracao.sh
```

Log diário: `/var/log/backup-aladdin.log`.

## Atualizar

```bash
sudo bash /var/www/aladdin/deploy/atualizar.sh
```

## Observações

- `.env.example` vem com `SESSION_DOMAIN=127.0.0.1`; o instalador troca pelo domínio,
  senão o login não funciona em produção.
- `QUEUE_CONNECTION=database`: a emissão de NFC-e roda no worker, sem travar o caixa.
- `modules/*` está no `.gitignore`. O módulo de NFC-e precisa de uma exceção
  (`!modules/NfceAladdin`) para ir para o repositório.
- O front (`public/build`) é versionado e **não é compilado na VM** por padrão: o build do
  Vite chega a ~1,4 GB de RAM. Depois de mexer em `resources/ts`/`resources/css`, rode
  `npm run build` no PC e commite o `public/build`. Para compilar na VM: `BUILD_FRONT=1`.
