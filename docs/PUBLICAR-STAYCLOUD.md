# Publicar na Staycloud (hospedagem compartilhada com cPanel)

Guia para colocar o app no ar no plano compartilhado. Os nomes dos menus podem variar um pouco no painel; quando algo não bater, me mande um print.

Requisitos que o plano já atende: PHP 8.4, MariaDB 10.11 e extensões `mbstring`, `curl`, `mysqli`.

## 1. Subdomínio

Crie um subdomínio só para o app, por exemplo `compras.seudominio.com.br`, separado dos sites que já existem na conta.

A **raiz do documento** (document root) do subdomínio precisa apontar para a pasta `public` do projeto, por exemplo `minha-compra-inteligente/public`. Isso impede que arquivos como `.env` fiquem acessíveis pela internet.

Ative o SSL gratuito (Let's Encrypt / AutoSSL) para o subdomínio. O PWA só pode ser instalado em endereço `https://`.

## 2. Banco de dados

Em **Bancos de dados MySQL**:

1. Crie o banco (ex.: `usuario_compras`).
2. Crie um usuário com senha forte.
3. Dê ao usuário **todos os privilégios** nesse banco.

O app cria as tabelas em `utf8mb4`, então acentos e emojis funcionam mesmo com o padrão `latin1` do servidor.

## 3. Código

Opção A, pelo GitHub (recomendada): use a integração **GitHub** do painel da Staycloud para importar o repositório `aviacaocruz-prog/minha-compra-inteligente` na pasta do subdomínio.

Opção B, por arquivo: baixe o .zip do repositório no GitHub e envie pelo **Gerenciador de arquivos**, extraindo na pasta do projeto.

A pasta `vendor` não vai no repositório. Se o painel tiver **Terminal** ou SSH, rode na pasta do projeto:

```bash
composer install --no-dev --optimize-autoloader
```

Se não houver terminal, gere a pasta `vendor` no computador com o mesmo comando e envie junto.

## 4. Arquivo .env

Copie `.env.example` para `.env` na pasta do projeto e ajuste:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://compras.seudominio.com.br

DB_DATABASE=usuario_compras
DB_USERNAME=usuario_app
DB_PASSWORD=a-senha-do-banco

MAIL_MAILER=smtp
MAIL_HOST=mail.seudominio.com.br
MAIL_PORT=465
MAIL_SCHEME=smtps
MAIL_USERNAME=nao-responda@seudominio.com.br
MAIL_PASSWORD=a-senha-do-email
MAIL_FROM_ADDRESS=nao-responda@seudominio.com.br

SESSION_SECURE_COOKIE=true
```

O e-mail é usado na recuperação de senha. Crie a conta `nao-responda@` em **E-mails** no painel.

## 5. Primeira execução

Com Terminal/SSH, na pasta do projeto:

```bash
php artisan key:generate
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Sem terminal: use o pacote .zip preparado pelo Claude (já vem com a pasta `vendor` e um código de instalação). Extraia o .zip em `/home/USUARIO/`, abra `https://SEU-ENDERECO/instalar.php`, digite o código e os dados do banco. A página cria o `.env`, roda as migrações e se desativa sozinha. O instalador só funciona se existir `storage/app/instalar-codigo.txt`, que não fica no repositório.

## 6. Tarefas agendadas

Em **Cron Jobs**, crie uma tarefa a cada minuto:

```
* * * * * cd /home/USUARIO/minha-compra-inteligente && php artisan schedule:run >> /dev/null 2>&1
```

Todo dia às 8h (horário de Brasília) o app gera os avisos de produtos vencendo e de estoque baixo (`php artisan avisos:diarios`). Sem o cron, os avisos de promoção continuam funcionando, mas os de vencimento e estoque não.

## 7. Atualizações

A cada nova versão: atualize o código (puxar do GitHub no painel), depois rode `php artisan migrate --force` e `php artisan optimize`.

## Conferência rápida

- `https://compras.seudominio.com.br/up` responde com página de status.
- `https://compras.seudominio.com.br/.env` **não** abre (se abrir, a raiz do documento não está em `public`).
- No celular, o Chrome oferece **Instalar app**.

## Câmera e cupom fiscal (etapa 3)

- A leitura de código de barras e de QR Code usa a câmera do celular e só funciona com o site em `https://`.
- Para ler a NFC-e, o servidor consulta os sites `.gov.br` das Secretarias da Fazenda. Se a hospedagem bloquear conexões de saída, a leitura avisa o erro e o usuário pode lançar os itens à mão.

## Inteligência artificial e privacidade (etapa 4)

1. Crie uma conta em https://platform.claude.com, adicione créditos e gere uma chave de API.
2. No `.env` do servidor, preencha `ANTHROPIC_API_KEY=` com a chave e rode `php artisan config:cache`.
3. Preencha também `APP_RESPONSAVEL` (seu nome ou empresa) e `APP_CONTATO` (e-mail para assuntos de privacidade). Eles aparecem em `/termos` e `/privacidade`.
4. Leituras de foto podem levar até um minuto. Se a hospedagem cortar antes, peça ao suporte para aumentar o `max_execution_time` do PHP para 180 segundos.
5. Cada usuário pode fazer até 6 leituras por minuto e 40 por hora, para controlar o custo.

Os textos de termos e privacidade são um modelo inicial. Vale uma revisão por um advogado antes de abrir o app ao público.

## Atualizar sem terminal

1. Envie o .zip da atualização para `/home/giuliana` e extraia lá (caminho `/`), substituindo os arquivos. O pacote traz só os arquivos alterados, nunca o `.env` nem os dados de `storage`.
2. Se a atualização mudar o banco, o pacote traz `storage/app/atualizar-codigo.txt`. Abra `https://compras.giulianaguimaraes.com.br/atualizar.php`, digite o código e clique em **Atualizar** (roda as migrações e refaz os caches). O código é apagado depois do uso.
3. Apague o .zip.
