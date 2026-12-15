<?php

namespace App\Enums;

/**
 * Papéis da plataforma (docs/02_ACTORS_AND_ACCESS.md).
 *
 * Um utilizador pode ter mais do que um papel. O papel nunca vem do cliente
 * da API: é atribuído pelo backend (registo) ou pela equipa (painel).
 */
enum RoleName: string
{
    case Cliente = 'cliente';
    case Entregador = 'entregador';
    case Parceiro = 'parceiro';
    case Operador = 'operador';
    case Admin = 'admin';

    /**
     * Papéis da equipa Yafika, os únicos que entram no painel /admin.
     *
     * @return list<self>
     */
    public static function staff(): array
    {
        return [self::Operador, self::Admin];
    }

    /**
     * Permissões que o papel tem por omissão. Admin tem todas.
     *
     * @return list<PermissionName>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => PermissionName::cases(),
            self::Operador => [
                PermissionName::UsersView,
                PermissionName::CouriersApprove,
                PermissionName::DeliveriesDispatch,
                PermissionName::CashManage,
                PermissionName::OrdersMonitor,
                PermissionName::OrdersIntervene,
                PermissionName::TicketsManage,
                PermissionName::RatingsModerate,
            ],
            default => [],
        };
    }
}
