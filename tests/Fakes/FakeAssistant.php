<?php

namespace Tests\Fakes;

use App\Services\Ai\Assistant;
use RuntimeException;

/**
 * Substitui a IA nos testes: devolve respostas prontas e guarda o que foi pedido.
 */
class FakeAssistant extends Assistant
{
    /** @var list<array{instrucoes: string, arquivos: int}> */
    public array $chamadas = [];

    /** @param  list<array<string, mixed>|RuntimeException>  $respostas */
    public function __construct(private array $respostas = [], bool $ativa = true)
    {
        parent::__construct($ativa ? 'chave-de-teste' : null, 'claude-opus-5-5');
    }

    public function json(string $instrucoes, array $esquema, array $arquivos = [], int $maxTokens = 16000): array
    {
        if (! $this->enabled()) {
            throw new RuntimeException('A inteligência artificial ainda não foi ativada neste app.');
        }

        $this->chamadas[] = ['instrucoes' => $instrucoes, 'arquivos' => count($arquivos)];
        $resposta = array_shift($this->respostas) ?? throw new RuntimeException('Sem resposta preparada.');

        if ($resposta instanceof RuntimeException) {
            throw $resposta;
        }

        return $resposta;
    }
}
