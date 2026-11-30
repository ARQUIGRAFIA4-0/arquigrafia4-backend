<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Jcupitt\Vips\Exception as VipsException;
use Jcupitt\Vips\Image as VipsImage;
use RuntimeException;

class UploadedPicture
{
    /**
     * Abre uma imagem enviada e aplica a orientação EXIF (fotos de celular).
     *
     * A rotação é um passo separado porque a opção `autorotate` só existe em alguns
     * loaders do libvips: com PNG ela lança "optional argument 'autorotate' does not exist".
     * Não usar `access => sequential` aqui: girar exige acesso aleatório aos pixels.
     */
    public static function load(string $contents): VipsImage
    {
        return VipsImage::newFromBuffer($contents)->autorot();
    }

    /**
     * Gera o avatar (quadrado de 400x400 em WebP) só em memória. Nada é gravado,
     * então um arquivo ilegível não afeta o avatar que já existe.
     */
    public static function avatar(string $contents): string
    {
        try {
            $image = self::load($contents);
            $side = min($image->width, $image->height);

            return $image
                ->crop(intdiv($image->width - $side, 2), intdiv($image->height - $side, 2), $side, $side)
                ->thumbnail_image(400, ['height' => 400, 'size' => 'force'])
                ->writeToBuffer('.webp', ['Q' => 82, 'strip' => true]);
        } catch (VipsException $e) {
            report($e);

            throw ValidationException::withMessages([
                'avatar' => 'Não foi possível processar este arquivo de imagem. Verifique se ele não está corrompido.',
            ]);
        }
    }

    /**
     * Grava o avatar em um arquivo temporário e só então substitui o destino:
     * se a gravação falhar, o arquivo anterior continua intacto.
     */
    public static function storeAvatar(string $path, string $webp): void
    {
        $disk = Storage::disk('public');
        $temporary = $path.'.'.Str::random(8).'.tmp';

        if (! $disk->put($temporary, $webp) || ! $disk->move($temporary, $path)) {
            $disk->delete($temporary);

            throw new RuntimeException("Não foi possível gravar o avatar em {$path}.");
        }
    }
}
