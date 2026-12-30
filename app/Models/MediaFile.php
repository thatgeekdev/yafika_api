<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Uma foto já reduzida, guardada na base de dados. Os bytes (coluna `data`) só se lêem
 * ao servir a imagem, por isso ficam fora do modelo.
 *
 * Quem usa a foto guarda só a referência "media:{id}.{hash}" (ver reference()).
 *
 * @property int $id
 * @property string $hash
 * @property string $mime
 * @property int $width
 * @property int $height
 * @property int $size_bytes
 * @property int|null $uploaded_by
 */
class MediaFile extends Model
{
    public const PREFIX = 'media:';

    /** Quantos caracteres do hash vão no endereço. */
    public const HASH_IN_URL = 12;

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['data'];

    public function reference(): string
    {
        return self::PREFIX.$this->id.'.'.substr($this->hash, 0, self::HASH_IN_URL);
    }

    public static function isReference(?string $value): bool
    {
        return $value !== null && str_starts_with($value, self::PREFIX);
    }

    /**
     * @return array{0: int, 1: string}|null id e início do hash
     */
    public static function parse(?string $reference): ?array
    {
        if (! self::isReference($reference) || ! preg_match('/^media:(\d+)\.([a-f0-9]{'.self::HASH_IN_URL.'})$/', (string) $reference, $m)) {
            return null;
        }

        return [(int) $m[1], $m[2]];
    }

    /** Os bytes da imagem, ou nulo se não existe. */
    public static function bytes(int $id): ?string
    {
        $data = DB::table('media_files')->where('id', $id)->value('data');

        if ($data === null) {
            return null;
        }

        return is_resource($data) ? (string) stream_get_contents($data) : (string) $data;
    }

    /** Apaga a foto a que a referência aponta. Referências antigas (disco) ficam como estão. */
    public static function forget(?string $reference): void
    {
        $parsed = self::parse($reference);

        if ($parsed !== null) {
            DB::table('media_files')->where('id', $parsed[0])->delete();
        }
    }
}
