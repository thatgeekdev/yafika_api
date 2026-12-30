<?php

namespace App\Support;

use App\Models\MediaFile;
use Illuminate\Support\Facades\Storage;

/**
 * Endereço público de uma imagem (foto de perfil, logótipo da loja, foto do
 * produto): guardada na base de dados ("media:…") ou, nas antigas, num disco. Os documentos privados dos entregadores nunca passam por aqui.
 */
final class MediaUrl
{
    public static function public(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        $parsed = MediaFile::parse($path);

        if ($parsed !== null) {
            return route('media.show', ['id' => $parsed[0], 'hash' => $parsed[1]]);
        }

        if (MediaFile::isReference($path)) {
            return null;
        }

        return Storage::disk((string) config('filesystems.media_disk'))->url($path);
    }
}
