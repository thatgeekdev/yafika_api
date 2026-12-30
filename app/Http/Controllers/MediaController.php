<?php

namespace App\Http\Controllers;

use App\Models\MediaFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serve as fotos guardadas na base de dados. Público (são fotos de perfil, logótipos e produtos),
 * mas só com o id e o início do hash certos, e com cache longo: a foto nova tem endereço novo.
 */
class MediaController extends Controller
{
    public function show(Request $request, int $id, string $hash): Response
    {
        $meta = DB::table('media_files')->where('id', $id)->first(['id', 'hash', 'mime', 'size_bytes']);

        if ($meta === null || ! str_starts_with((string) $meta->hash, $hash)) {
            abort(404);
        }

        $etag = '"'.$meta->hash.'"';
        $headers = [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, $headers);
        }

        $bytes = MediaFile::bytes($id);

        if ($bytes === null) {
            abort(404);
        }

        return response($bytes, 200, $headers + ['Content-Type' => $meta->mime, 'Content-Length' => (string) strlen($bytes)]);
    }
}
