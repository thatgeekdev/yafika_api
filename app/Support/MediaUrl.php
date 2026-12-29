<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Endereço público de uma imagem do catálogo (logótipo da loja, foto do
 * produto). Os documentos privados dos entregadores nunca passam por aqui.
 */
final class MediaUrl
{
    public static function public(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return Storage::disk((string) config('filesystems.media_disk'))->url($path);
    }
}
