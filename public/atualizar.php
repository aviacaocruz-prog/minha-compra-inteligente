<?php

/**
 * Aplica uma atualização pelo navegador (hospedagem sem terminal): roda as
 * migrações do banco e refaz os caches.
 *
 * Só funciona quando existe storage/app/atualizar-codigo.txt (vem no .zip da
 * atualização, nunca no repositório) e quem abre a página digita esse código.
 * Depois de usado, o código é apagado e a página volta a ficar desativada.
 */

declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;

$raiz = dirname(__DIR__);
$arquivoCodigo = $raiz.'/storage/app/atualizar-codigo.txt';

header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

function pagina(string $titulo, string $corpo): never
{
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<title>Atualizar · Minha Compra Inteligente</title><style>'
        .'body{font-family:system-ui,sans-serif;background:#f0fdf4;color:#0f172a;margin:0;padding:24px 16px}'
        .'main{max-width:560px;margin:0 auto;background:#fff;border-radius:16px;padding:24px;box-shadow:0 1px 3px #0002}'
        .'h1{font-size:22px;margin:0 0 4px}p{line-height:1.5}'
        .'label{display:block;font-size:14px;font-weight:600;margin:14px 0 4px}'
        .'input{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #cbd5e1;border-radius:10px;font-size:16px}'
        .'button{margin-top:20px;width:100%;padding:12px;border:0;border-radius:10px;background:#079652;color:#fff;font-size:16px;font-weight:600;cursor:pointer}'
        .'.erro{background:#fef2f2;color:#b91c1c;padding:10px 12px;border-radius:10px}.ok{color:#047857}'
        .'pre{background:#f1f5f9;padding:12px;border-radius:10px;font-size:12px;white-space:pre-wrap;word-break:break-word}'
        .'</style></head><body><main><h1>'.$titulo.'</h1>'.$corpo.'</main></body></html>';
    exit;
}

if (! is_file($arquivoCodigo) || ! is_file($raiz.'/.env')) {
    http_response_code(404);
    pagina('Nada para atualizar', '<p>Esta página só funciona logo depois de extrair um pacote de atualização.</p>');
}

$codigoCerto = trim((string) file_get_contents($arquivoCodigo));
$erro = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (! hash_equals($codigoCerto, trim((string) ($_POST['codigo'] ?? '')))) {
        sleep(2);
        $erro = 'Código incorreto.';
    } else {
        $saida = '';

        try {
            require $raiz.'/vendor/autoload.php';
            $app = require $raiz.'/bootstrap/app.php';
            $kernel = $app->make(Kernel::class);
            $kernel->bootstrap();

            foreach ([
                ['config:clear', []],
                ['migrate', ['--force' => true]],
                ['config:cache', []],
                ['route:clear', []], // sem cache de rotas: telas novas funcionam mesmo sem rodar esta página
                ['view:clear', []],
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

            @unlink($arquivoCodigo);
        } catch (Throwable $e) {
            pagina('A atualização parou', '<p class="erro">'.$h($e->getMessage()).'</p><pre>'.$h($saida).'</pre><p>Mande um print desta tela para o Claude. Você pode recarregar a página e tentar de novo.</p>');
        }

        pagina('App atualizado ✅', '<p class="ok">Tudo pronto. Pode fechar esta página e abrir o app.</p>'
            .'<details><summary>Detalhes técnicos</summary><pre>'.$h($saida).'</pre></details>');
    }
}

pagina('Atualizar Minha Compra Inteligente',
    '<p>Digite o código da atualização para aplicar as mudanças no banco de dados.</p>'
    .($erro ? '<p class="erro">'.$h($erro).'</p>' : '')
    .'<form method="post"><label for="codigo">Código da atualização</label>'
    .'<input id="codigo" name="codigo" required autocomplete="off">'
    .'<button>Atualizar</button></form>'
);
