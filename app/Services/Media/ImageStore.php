<?php

namespace App\Services\Media;

use App\Exceptions\ApiException;
use App\Models\MediaFile;
use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Recebe uma foto, confere que é mesmo uma imagem, endireita-a, reduz e guarda-a na base de dados.
 *
 * - só JPEG, PNG e WebP (pelo conteúdo, não pela extensão);
 * - ao reencodar com GD saem os metadados (localização, máquina, data);
 * - sai em WebP (ou JPEG, se o PHP não tiver WebP), com o lado maior limitado.
 */
class ImageStore
{
    public const MAX_INPUT_BYTES = 5 * 1024 * 1024;

    /** Contra "bombas" de descompressão: fotos de telemóvel de 12 a 50 MP passam. */
    public const MAX_PIXELS = 60_000_000;

    public const QUALITY = 80;

    public function storeUpload(UploadedFile $file, ?User $by, int $maxSide = 1024, bool $square = false): MediaFile
    {
        return $this->store((string) $file->get(), $by, $maxSide, $square);
    }

    /**
     * @throws ApiException quando o ficheiro não é uma imagem aceite
     */
    public function store(string $bytes, ?User $by, int $maxSide = 1024, bool $square = false): MediaFile
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_INPUT_BYTES) {
            throw new ApiException('invalid_image', 'A foto é demasiado grande. O máximo é 5 MB.', 422);
        }

        $info = @getimagesizefromstring($bytes);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] < 1 || $info[1] < 1) {
            throw new ApiException('invalid_image', 'Envia uma foto em JPEG, PNG ou WebP.', 422);
        }

        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new ApiException('invalid_image', 'A foto tem dimensões demasiado grandes.', 422);
        }

        $source = @imagecreatefromstring($bytes);

        if (! $source instanceof GdImage) {
            throw new ApiException('invalid_image', 'Não foi possível ler esta foto. Tenta outra.', 422);
        }

        $source = $this->upright($source, $info[2] === IMAGETYPE_JPEG ? $bytes : null);
        $image = $this->fit($source, $maxSide, $square);

        $webp = function_exists('imagewebp');
        $mime = $webp ? 'image/webp' : 'image/jpeg';

        ob_start();
        $webp ? imagewebp($image, null, self::QUALITY) : imagejpeg($image, null, 85);
        $out = (string) ob_get_clean();

        $width = imagesx($image);
        $height = imagesy($image);

        if ($out === '' || strlen($out) > 2 * 1024 * 1024) {
            throw new ApiException('invalid_image', 'Não foi possível preparar esta foto. Tenta outra.', 422);
        }

        return $this->insert($out, $mime, $width, $height, $by);
    }

    private function insert(string $out, string $mime, int $width, int $height, ?User $by): MediaFile
    {
        $hash = hash('sha256', $out);

        return DB::transaction(function () use ($out, $mime, $width, $height, $by, $hash): MediaFile {
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, $out);
            rewind($stream);

            $statement = DB::connection()->getPdo()->prepare(
                'INSERT INTO media_files (hash, mime, width, height, size_bytes, uploaded_by, data) VALUES (:hash, :mime, :width, :height, :size, :by, :data) RETURNING id',
            );
            $by_id = $by?->id;
            $size = strlen($out);
            $statement->bindValue(':hash', $hash);
            $statement->bindValue(':mime', $mime);
            $statement->bindValue(':width', $width, PDO::PARAM_INT);
            $statement->bindValue(':height', $height, PDO::PARAM_INT);
            $statement->bindValue(':size', $size, PDO::PARAM_INT);
            $statement->bindValue(':by', $by_id, $by_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $statement->bindParam(':data', $stream, PDO::PARAM_LOB);
            $statement->execute();

            return MediaFile::query()->findOrFail((int) $statement->fetchColumn());
        });
    }

    /** Endireita fotos de telemóvel que vêm "deitadas" (orientação EXIF). */
    private function upright(GdImage $image, ?string $jpegBytes): GdImage
    {
        if ($jpegBytes === null || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($jpegBytes));
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        return imagerotate($image, $angle, 0) ?: $image;
    }

    /** Reduz sem esticar nunca; no modo quadrado corta o centro (para fotos de perfil). */
    private function fit(GdImage $source, int $maxSide, bool $square): GdImage
    {
        $w = imagesx($source);
        $h = imagesy($source);

        if ($square) {
            $side = min($w, $h);
            $target = min($side, $maxSide);
            $out = $this->canvas($target, $target);
            imagecopyresampled($out, $source, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $target, $target, $side, $side);

            return $out;
        }

        $scale = min(1.0, $maxSide / max($w, $h));
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));
        $out = $this->canvas($tw, $th);
        imagecopyresampled($out, $source, 0, 0, 0, 0, $tw, $th, $w, $h);

        return $out;
    }

    private function canvas(int $w, int $h): GdImage
    {
        $canvas = imagecreatetruecolor($w, $h);

        if (function_exists('imagewebp')) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 255, 255, 255, 127));
        } else {
            imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        }

        return $canvas;
    }
}
