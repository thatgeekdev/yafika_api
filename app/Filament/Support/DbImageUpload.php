<?php

namespace App\Filament\Support;

use App\Exceptions\ApiException;
use App\Models\MediaFile;
use App\Services\Media\ImageStore;
use App\Support\MediaUrl;
use Filament\Forms\Components\FileUpload;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Campo de foto dos painéis que guarda na base de dados (sem disco nem S3).
 * O valor guardado na loja ou no produto é a referência "media:…".
 */
final class DbImageUpload
{
    public static function make(string $name, string $label, int $maxSide = 1024): FileUpload
    {
        return FileUpload::make($name)
            ->label($label)
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(5120)
            ->imagePreviewHeight('160')
            ->saveUploadedFileUsing(function (TemporaryUploadedFile $file) use ($name, $maxSide): string {
                try {
                    return app(ImageStore::class)->storeUpload($file, auth()->user(), $maxSide)->reference();
                } catch (ApiException $e) {
                    throw ValidationException::withMessages(['data.'.$name => $e->getMessage()]);
                }
            })
            ->getUploadedFileUsing(fn (string $file): ?array => MediaFile::isReference($file)
                ? ['name' => 'foto', 'size' => 0, 'type' => 'image/webp', 'url' => MediaUrl::public($file)]
                : null)
            ->deleteUploadedFileUsing(fn (string $file) => MediaFile::forget($file));
    }
}
