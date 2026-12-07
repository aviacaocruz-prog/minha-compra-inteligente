<?php

namespace App\Support;

/**
 * Reduz fotos (principalmente as tiradas com o celular) para um tamanho leve.
 * Se o servidor não tiver a extensão GD, devolve null e a foto fica como veio.
 */
class Imagem
{
    /**
     * Devolve os bytes de um JPEG com no máximo $lado pixels no maior lado,
     * já girado conforme a orientação gravada pela câmera, ou null se não der.
     */
    public static function reduzir(string $bytes, int $lado = 1200, int $qualidade = 80): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);
        if (! $info || $info[0] < 1 || $info[1] < 1) {
            return null;
        }

        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return null;
        }

        $img = self::endireitar($img, $bytes, $info[2] ?? null);
        $largura = imagesx($img);
        $altura = imagesy($img);
        $escala = min(1, $lado / max($largura, $altura));
        $novaLargura = max(1, (int) round($largura * $escala));
        $novaAltura = max(1, (int) round($altura * $escala));

        $tela = imagecreatetruecolor($novaLargura, $novaAltura);
        // Fundo branco para PNG/WebP com transparência.
        imagefill($tela, 0, 0, imagecolorallocate($tela, 255, 255, 255));
        imagecopyresampled($tela, $img, 0, 0, 0, 0, $novaLargura, $novaAltura, $largura, $altura);
        imageinterlace($tela, true);

        ob_start();
        imagejpeg($tela, null, $qualidade);
        $saida = (string) ob_get_clean();
        imagedestroy($img);
        imagedestroy($tela);

        return $saida !== '' ? $saida : null;
    }

    /** Aplica a orientação EXIF (fotos de celular costumam vir "deitadas"). */
    private static function endireitar(\GdImage $img, string $bytes, ?int $tipo): \GdImage
    {
        if ($tipo !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $img;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $graus = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $graus ? (imagerotate($img, $graus, 0) ?: $img) : $img;
    }
}
