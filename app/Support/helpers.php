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

        $numero = (float) $value;
        $texto = 'R$ '.number_format(abs($numero), 2, ',', '.');

        return $numero < 0 && round($numero, 2) !== 0.0 ? '-'.$texto : $texto;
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

if (! function_exists('parse_decimal')) {
    /**
     * Converte quantidade digitada ("1,5", "0.250") em número. Vazio vira nulo.
     */
    function parse_decimal(int|float|string|null $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if ($value === null || trim($value) === '') {
            return null;
        }

        $clean = preg_replace('/[^\d,.\-]/', '', $value);

        if (str_contains($clean, ',')) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        }

        return is_numeric($clean) ? (float) $clean : null;
    }
}

if (! function_exists('qtd')) {
    /**
     * Formata quantidade sem zeros sobrando: 2.000 => "2", 1.500 => "1,5".
     */
    function qtd(int|float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        $formatted = number_format((float) $value, 3, ',', '.');

        return rtrim(rtrim($formatted, '0'), ',');
    }
}
