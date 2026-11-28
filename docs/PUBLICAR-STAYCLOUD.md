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

Sem terminal: me avise, que eu preparo uma rota de instalação protegida por senha para rodar esses passos pelo navegador, e depois a removemos.

## 6. Tarefas agendadas

Em **Cron Jobs**, crie uma tarefa a cada minuto:

```
* * * * * cd /home/USUARIO/minha-compra-inteligente && php artisan schedule:run >> /dev/null 2>&1
```

Ainda não há tarefas agendadas na etapa 1; elas chegam com os alertas de vencimento e as notificações.

## 7. Atualizações

A cada nova versão: atualize o código (puxar do GitHub no painel), depois rode `php artisan migrate --force` e `php artisan optimize`.

## Conferência rápida

- `https://compras.seudominio.com.br/up` responde com página de status.
- `https://compras.seudominio.com.br/.env` **não** abre (se abrir, a raiz do documento não está em `public`).
- No celular, o Chrome oferece **Instalar app**.

## Câmera e cupom fiscal (etapa 3)

- A leitura de código de barras e de QR Code usa a câmera do celular e só funciona com o site em `https://`.
- Para ler a NFC-e, o servidor consulta os sites `.gov.br` das Secretarias da Fazenda. Se a hospedagem bloquear conexões de saída, a leitura avisa o erro e o usuário pode lançar os itens à mão.
