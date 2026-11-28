<?php

if (! function_exists('brl')) {
    /**
     * Formata um valor em reais: 1234.5 => "R$ 1.234,50". Nulo vira "—".
     */
    function brl(int|float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return 'R$ '.number_format((float) $value, 2, ',', '.');
    }
}

if (! function_exists('parse_brl')) {
    /**
     * Converte texto digitado em reais para número: "R$ 1.234,50" => 1234.5.
     */
    function parse_brl(?string $value): ?float
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $clean = preg_replace('/[^\d,.\-]/', '', $value);

        if (str_contains($clean, ',')) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        }

        return is_numeric($clean) ? round((float) $clean, 2) : null;
    }
}
