<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Messages\JSONOutputFormat;
use Anthropic\Messages\OutputConfig;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Acesso ao Claude (Anthropic) para tarefas de leitura e sugestão.
 *
 * Toda resposta vem em JSON validado por esquema. O que a IA devolve é sempre
 * mostrado ao usuário para conferência antes de ser salvo.
 */
class Assistant
{
    /** Lado maior da imagem enviada; fotos maiores são reduzidas antes do envio. */
    private const LADO_MAXIMO = 2000;

    public const TIPOS_ACEITOS = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    private ?Client $client = null;

    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly float $timeout = 120,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('services.anthropic.key') ?: null,
            (string) config('services.anthropic.model', 'claude-opus-5-5'),
            (float) config('services.anthropic.timeout', 120),
        );
    }

    public function enabled(): bool
    {
        return filled($this->apiKey);
    }

    /**
     * Envia instruções (e, se houver, fotos ou PDFs) e devolve o JSON no formato do esquema.
     *
     * @param  list<UploadedFile>  $arquivos
     * @param  array<string, mixed>  $esquema
     * @return array<string, mixed>
     */
    public function json(string $instrucoes, array $esquema, array $arquivos = [], int $maxTokens = 16000): array
    {
        if (! $this->enabled()) {
            throw new RuntimeException('A inteligência artificial ainda não foi ativada neste app.');
        }

        $conteudo = array_map(fn (UploadedFile $f) => $this->block($f), $arquivos);
        $conteudo[] = ['type' => 'text', 'text' => $instrucoes];

        try {
            $resposta = $this->client()->messages->create(
                model: $this->model,
                maxTokens: $maxTokens,
                messages: [['role' => 'user', 'content' => $conteudo]],
                outputConfig: OutputConfig::with(format: JSONOutputFormat::with(schema: $esquema)),
                requestOptions: ['timeout' => $this->timeout, 'maxRetries' => 1],
            );
        } catch (AnthropicException $e) {
            Log::warning('Falha ao chamar a IA', ['erro' => $e->getMessage()]);

            throw new RuntimeException('O serviço de inteligência artificial não respondeu agora. Tente de novo em instantes.', previous: $e);
        }

        if ($resposta->stopReason === 'refusal') {
            throw new RuntimeException('A inteligência artificial não aceitou este arquivo. Tente outra foto.');
        }
        if ($resposta->stopReason === 'max_tokens') {
            throw new RuntimeException('O conteúdo é grande demais para ler de uma vez. Tente uma foto com menos itens.');
        }

        foreach ($resposta->content as $bloco) {
            if ($bloco->type === 'text') {
                $dados = json_decode($bloco->text, true);
                if (is_array($dados)) {
                    return $dados;
                }
            }
        }

        throw new RuntimeException('Não consegui entender a resposta da inteligência artificial. Tente de novo.');
    }

    private function client(): Client
    {
        return $this->client ??= new Client(apiKey: $this->apiKey);
    }

    /**
     * @return array<string, mixed>
     */
    private function block(UploadedFile $arquivo): array
    {
        $tipo = $arquivo->getMimeType();

        if ($tipo === 'application/pdf') {
            return ['type' => 'document', 'source' => [
                'type' => 'base64', 'mediaType' => 'application/pdf',
                'data' => base64_encode((string) file_get_contents($arquivo->getRealPath())),
            ]];
        }

        if (! in_array($tipo, self::TIPOS_ACEITOS, true)) {
            throw new RuntimeException('Formato de arquivo não aceito. Envie uma foto (JPG, PNG ou WEBP) ou um PDF.');
        }

        [$bytes, $tipo] = $this->shrink((string) file_get_contents($arquivo->getRealPath()), $tipo);

        return ['type' => 'image', 'source' => [
            'type' => 'base64', 'mediaType' => $tipo, 'data' => base64_encode($bytes),
        ]];
    }

    /**
     * Reduz fotos grandes de celular para caber no limite da API e enviar mais rápido.
     *
     * @return array{0: string, 1: string}
     */
    private function shrink(string $bytes, string $tipo): array
    {
        if (! function_exists('imagecreatefromstring')) {
            return [$bytes, $tipo];
        }

        $info = @getimagesizefromstring($bytes);
        if (! $info || max($info[0], $info[1]) <= self::LADO_MAXIMO && strlen($bytes) < 3_500_000) {
            return [$bytes, $tipo];
        }

        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return [$bytes, $tipo];
        }

        $escala = min(1, self::LADO_MAXIMO / max($info[0], $info[1]));
        $menor = imagescale($img, max(1, (int) round($info[0] * $escala)), max(1, (int) round($info[1] * $escala)));

        ob_start();
        imagejpeg($menor ?: $img, null, 85);
        $saida = (string) ob_get_clean();

        return [$saida, 'image/jpeg'];
    }
}
