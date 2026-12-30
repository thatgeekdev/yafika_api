<?php

namespace App\Filament\Resources;

use Filament\Resources\Resource;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Base dos recursos do painel: só a equipa com a permissão certa os vê, e
 * ninguém cria nem apaga registos por aqui. Os registos financeiros e os
 * pedidos mudam só pelos serviços da API.
 */
abstract class ReadOnlyResource extends Resource
{
    /**
     * As policies da API protegem o cliente (cada um vê o seu); a equipa não
     * passa por elas. Aqui decidem só as permissões, nos métodos canX() abaixo.
     */
    public static function getAuthorizationResponse(string|\UnitEnum $action, ?Model $record = null): Response
    {
        return Response::allow();
    }

    /** Permissão (spatie) necessária para ver este recurso. */
    protected static ?string $permission = null;

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user !== null && (static::$permission === null || $user->can(static::$permission));
    }

    /** Quem vê a lista vê cada registo; a regra é a permissão, não as policies da API. */
    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }
}
