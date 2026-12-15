<?php

namespace App\Enums;

/**
 * Permissões granulares. Só existem as que já têm uma acção que as usa
 * (painel de administração e aprovação de entregadores); as outras chegam
 * com as funcionalidades.
 */
enum PermissionName: string
{
    case UsersView = 'users.view';
    case UsersUpdate = 'users.update';
    case UsersSuspend = 'users.suspend';
    case UsersManageRoles = 'users.manage_roles';
    case CouriersApprove = 'couriers.approve';
    case AuditLogsView = 'audit_logs.view';
    case PricingManage = 'pricing.manage';
    case PaymentsRefund = 'payments.refund';
    case DeliveriesDispatch = 'deliveries.dispatch';
    case CashManage = 'cash.manage';
    case SettingsManage = 'settings.manage';
    case SettlementsManage = 'settlements.manage';
    case TicketsManage = 'tickets.manage';
    case RatingsModerate = 'ratings.moderate';
    case OrdersMonitor = 'orders.monitor';
    case OrdersIntervene = 'orders.intervene';
}
