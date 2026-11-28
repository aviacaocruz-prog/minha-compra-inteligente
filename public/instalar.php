<?php

/**
 * Instalador pelo navegador, para hospedagens sem terminal.
 *
 * Só funciona quando existe o arquivo storage/app/instalar-codigo.txt (vem no
 * pacote .zip, não no repositório) e quem abre a página digita esse código.
 * Depois de instalar, a página se desativa sozinha.
 */

declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;

$raiz = dirname(__DIR__);
$arquivoCodigo = $raiz.'/storage/app/instalar-codigo.txt';
$arquivoFeito = $raiz.'/storage/app/instalado.txt';

header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

function pagina(string $titulo, string $corpo): never
{
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<title>Instalar · Minha Compra Inteligente</title><style>'
        .'body{font-family:system-ui,sans-serif;background:#f0fdf4;color:#0f172a;margin:0;padding:24px 16px}'
        .'main{max-width:560px;margin:0 auto;background:#fff;border-radius:16px;padding:24px;box-shadow:0 1px 3px #0002}'
        .'h1{font-size:22px;margin:0 0 4px}h2{font-size:16px;margin:24px 0 8px}p{line-height:1.5}'
        .'label{display:block;font-size:14px;font-weight:600;margin:14px 0 4px}small{color:#64748b;font-weight:400}'
        .'input{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #cbd5e1;border-radius:10px;font-size:16px}'
        .'button{margin-top:20px;width:100%;padding:12px;border:0;border-radius:10px;background:#079652;color:#fff;font-size:16px;font-weight:600;cursor:pointer}'
        .'.erro{background:#fef2f2;color:#b91c1c;padding:10px 12px;border-radius:10px}.ok{color:#047857}'
        .'pre{background:#f1f5f9;padding:12px;border-radius:10px;font-size:12px;white-space:pre-wrap;word-break:break-word}'
        .'</style></head><body><main><h1>'.$titulo.'</h1>'.$corpo.'</main></body></html>';
    exit;
}

if (is_file($arquivoFeito) || ! is_file($arquivoCodigo)) {
    http_response_code(404);
    pagina('Instalação desativada', '<p>O app já foi instalado ou esta página não está liberada. Pode apagar o arquivo <code>public/instalar.php</code>.</p>');
}

$codigoCerto = trim((string) file_get_contents($arquivoCodigo));

// Requisitos do servidor
$faltando = [];
if (PHP_VERSION_ID < 80300) {
    $faltando[] = 'PHP 8.3 ou mais novo (este servidor tem '.PHP_VERSION.')';
}
foreach (['pdo_mysql', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'fileinfo', 'curl', 'dom'] as $ext) {
    if (! extension_loaded($ext)) {
        $faltando[] = 'extensão PHP '.$ext;
    }
}
if (! is_dir($raiz.'/vendor')) {
    $faltando[] = 'pasta vendor (o pacote .zip não foi extraído por completo)';
}
foreach (['storage', 'bootstrap/cache'] as $pasta) {
    if (! is_writable($raiz.'/'.$pasta)) {
        $faltando[] = 'permissão de escrita na pasta '.$pasta;
    }
}
if (! is_writable($raiz)) {
    $faltando[] = 'permissão de escrita na pasta do app (para criar o .env)';
}
if ($faltando) {
    pagina('Falta algo no servidor', '<p class="erro">'.implode('<br>', array_map($h, $faltando)).'</p><p>Mande um print desta tela para o Claude.</p>');
}

$host = preg_replace('/[^a-z0-9.\-:]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
$v = [
    'codigo' => '', 'db_name' => '', 'db_user' => '', 'db_pass' => '', 'app_url' => 'https://'.$host,
    'responsavel' => '', 'contato' => '', 'anthropic' => '',
    'mail_user' => '', 'mail_pass' => '', 'mail_host' => '',
];
$erro = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    foreach ($v as $k => $_) {
        $v[$k] = trim((string) ($_POST[$k] ?? ''));
    }

    if (! hash_equals($codigoCerto, $v['codigo'])) {
        sleep(2);
        $erro = 'Código de instalação incorreto.';
    } elseif ($v['db_name'] === '' || $v['db_user'] === '') {
        $erro = 'Informe o nome do banco e o usuário.';
    } elseif (! preg_match('#^https://[a-z0-9.\-]+(:\d+)?$#i', $v['app_url'])) {
        $erro = 'O endereço do app deve começar com https:// e não ter barra no final.';
    } else {
        try {
            new PDO('mysql:host=localhost;port=3306;dbname='.$v['db_name'].';charset=utf8mb4', $v['db_user'], $v['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (Throwable $e) {
            $erro = 'Não consegui conectar ao banco: '.$e->getMessage();
        }
    }

    if ($erro === null) {
        $q = fn (string $s) => '"'.addcslashes($s, '"\\$').'"';
        $temEmail = $v['mail_user'] !== '' && $v['mail_pass'] !== '';
        $mailHost = $v['mail_host'] !== '' ? $v['mail_host'] : 'mail.'.preg_replace('/^[^.]+\./', '', $host);

        $env = [
            'APP_NAME' => $q('Minha Compra Inteligente'),
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_DEBUG' => 'false',
            'APP_URL' => $v['app_url'],
            'APP_TIMEZONE' => 'America/Sao_Paulo',
            'APP_LOCALE' => 'pt_BR',
            'APP_FALLBACK_LOCALE' => 'pt_BR',
            'APP_FAKER_LOCALE' => 'pt_BR',
            'APP_MAINTENANCE_DRIVER' => 'file',
            'APP_RESPONSAVEL' => $q($v['responsavel']),
            'APP_CONTATO' => $q($v['contato']),
            'BCRYPT_ROUNDS' => '12',
            'LOG_CHANNEL' => 'daily',
            'LOG_LEVEL' => 'warning',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => 'localhost',
            'DB_PORT' => '3306',
            'DB_DATABASE' => $q($v['db_name']),
            'DB_USERNAME' => $q($v['db_user']),
            'DB_PASSWORD' => $q($v['db_pass']),
            'DB_CHARSET' => 'utf8mb4',
            'DB_COLLATION' => 'utf8mb4_unicode_ci',
            'SESSION_DRIVER' => 'database',
            'SESSION_LIFETIME' => '10080',
            'SESSION_SECURE_COOKIE' => 'true',
            'FILESYSTEM_DISK' => 'local',
            'QUEUE_CONNECTION' => 'sync',
            'CACHE_STORE' => 'database',
            'MAIL_MAILER' => $temEmail ? 'smtp' : 'log',
            'MAIL_SCHEME' => 'smtps',
            'MAIL_HOST' => $mailHost,
            'MAIL_PORT' => '465',
            'MAIL_USERNAME' => $q($v['mail_user']),
            'MAIL_PASSWORD' => $q($v['mail_pass']),
            'MAIL_FROM_ADDRESS' => $q($v['mail_user'] ?: 'nao-responda@'.$host),
            'MAIL_FROM_NAME' => $q('Minha Compra Inteligente'),
            'ANTHROPIC_API_KEY' => $q($v['anthropic']),
            'ANTHROPIC_MODEL' => 'claude-opus-5-5',
        ];

        $texto = '';
        foreach ($env as $k => $valor) {
            $texto .= $k.'='.$valor."\n";
        }

        if (file_put_contents($raiz.'/.env', $texto, LOCK_EX) === false) {
            $erro = 'Não consegui gravar o arquivo .env.';
        } else {
            @chmod($raiz.'/.env', 0600);
            $saida = '';

            try {
                require $raiz.'/vendor/autoload.php';
                $app = require $raiz.'/bootstrap/app.php';
                $kernel = $app->make(Kernel::class);
                $kernel->bootstrap();

                foreach ([
                    ['migrate', ['--force' => true]],
                    ['storage:link', []],
                    ['config:cache', []],
                    ['route:cache', []],
                    ['view:cache', []],
                ] as [$comando, $args]) {
                    try {
                        $kernel->call($comando, $args);
                        $saida .= '✔ '.$comando."\n".trim($kernel->output())."\n\n";
                    } catch (Throwable $e) {
                        if ($comando === 'migrate') {
                            throw $e;
                        }
                        $saida .= '• '.$comando.' não rodou (não impede o uso): '.$e->getMessage()."\n\n";
                    }
                }

                file_put_contents($arquivoFeito, date('c'));
                @unlink($arquivoCodigo);
                @unlink(__FILE__);
            } catch (Throwable $e) {
                pagina('A instalação parou', '<p class="erro">'.$h($e->getMessage()).'</p><pre>'.$h($saida).'</pre><p>Mande um print desta tela para o Claude. Você pode recarregar a página e tentar de novo.</p>');
            }

            pagina('App instalado ✅', '<p class="ok">Tudo pronto. Esta página de instalação foi desativada.</p>'
                .'<p><a href="'.$h($v['app_url']).'/cadastrar">Abrir o app e criar sua conta</a></p>'
                .'<details><summary>Detalhes técnicos</summary><pre>'.$h($saida).'</pre></details>');
        }
    }
}

$campo = function (string $nome, string $rotulo, string $tipo = 'text', string $dica = '', bool $obrigatorio = false) use ($v, $h) {
    return '<label for="'.$nome.'">'.$rotulo.($dica ? ' <small>'.$dica.'</small>' : '').'</label>'
        .'<input id="'.$nome.'" name="'.$nome.'" type="'.$tipo.'" value="'.($tipo === 'password' ? '' : $h($v[$nome])).'"'
        .($obrigatorio ? ' required' : '').' autocomplete="off">';
};

pagina('Instalar Minha Compra Inteligente',
    '<p>Preencha uma única vez. Os dados ficam só no arquivo <code>.env</code> do servidor.</p>'
    .($erro ? '<p class="erro">'.$h($erro).'</p>' : '')
    .'<form method="post">'
    .$campo('codigo', 'Código de instalação', 'text', '(o Claude te passou)', true)
    .'<h2>Banco de dados</h2>'
    .$campo('db_name', 'Nome do banco', 'text', 'ex.: giuliana_compras', true)
    .$campo('db_user', 'Usuário do banco', 'text', 'ex.: giuliana_app', true)
    .$campo('db_pass', 'Senha do banco', 'password', '', true)
    .'<h2>App</h2>'
    .$campo('app_url', 'Endereço do app', 'url', '', true)
    .$campo('responsavel', 'Responsável', 'text', '(seu nome ou empresa, aparece nos termos)')
    .$campo('contato', 'E-mail de contato', 'email', '(para assuntos de privacidade)')
    .$campo('anthropic', 'Chave da Anthropic', 'password', '(opcional, ativa a IA)')
    .'<h2>E-mail para recuperar senha <small>(opcional)</small></h2>'
    .$campo('mail_user', 'Conta de e-mail', 'email', 'ex.: nao-responda@seudominio.com.br')
    .$campo('mail_pass', 'Senha do e-mail', 'password')
    .$campo('mail_host', 'Servidor SMTP', 'text', '(deixe vazio para usar mail.seudominio)')
    .'<button>Instalar</button></form>'
);
