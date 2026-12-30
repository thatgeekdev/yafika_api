<?php

namespace App\Filament\Resources\Stores\Pages;

use App\Filament\Resources\Stores\StoreResource;
use App\Models\Store;
use App\Services\Admin\AuditLogger;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateStore extends CreateRecord
{
    protected static string $resource = StoreResource::class;

    /** Depois de criar a loja, abre-a para juntar o dono. */
    protected function getRedirectUrl(): string
    {
        return StoreResource::getUrl('edit', ['record' => $this->getRecord()]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Model {
            $values = StoreResource::toValues($data);
            $values['slug'] = $this->uniqueSlug($values['name']);

            $store = Store::query()->create($values);
            $this->categories($store, $data);

            app(AuditLogger::class)->record('store.created', $store, [], $store->only(array_keys($values)), auth()->user());

            return $store;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function categories(Store $store, array $data): void
    {
        $store->categories()->sync($data['categories'] ?? []);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 140, '') ?: 'loja';
        $slug = $base;
        $n = 2;

        while (Store::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$n}";
            $n++;
        }

        return $slug;
    }
}
