<?php

namespace App\Filament\Support;

use BackedEnum;

/**
 * Textos e formatos partilhados pelos painéis: dinheiro em centavos inteiros,
 * estados em português de Moçambique.
 */
final class Painel
{
    /** Centavos inteiros para "1 234,56 MT", sem passar por float. */
    public static function mt(?int $minor): string
    {
        if ($minor === null) {
            return '—';
        }

        $sign = $minor < 0 ? '-' : '';
        $abs = abs($minor);

        return sprintf('%s%s,%02d MT', $sign, number_format(intdiv($abs, 100), 0, '', ' '), $abs % 100);
    }

    public const ORDER = [
        'awaiting_payment' => 'A aguardar pagamento',
        'pending_partner' => 'A aguardar a loja',
        'accepted' => 'Aceite pela loja',
        'rejected' => 'Recusado pela loja',
        'preparing' => 'Em preparação',
        'ready_for_pickup' => 'Pronto para recolha',
        'completed' => 'Entregue',
        'cancelled' => 'Cancelado',
    ];

    public const PAYMENT = [
        'pending' => 'Pendente',
        'paid' => 'Pago',
        'failed' => 'Falhou',
        'expired' => 'Expirado',
        'cancelled' => 'Cancelado',
        'partially_refunded' => 'Reembolsado em parte',
        'refunded' => 'Reembolsado',
    ];

    public const TICKET = [
        'open' => 'Aberto',
        'in_progress' => 'Em tratamento',
        'resolved' => 'Resolvido',
        'closed' => 'Fechado',
    ];

    public const USER = [
        'active' => 'Activa',
        'pending' => 'Pendente',
        'suspended' => 'Suspensa',
    ];

    public const COURIER = [
        'pending' => 'Pendente',
        'approved' => 'Aprovado',
        'rejected' => 'Rejeitado',
    ];

    public const VEHICLE = [
        'mota' => 'Mota',
        'bicicleta' => 'Bicicleta',
        'carro' => 'Carro',
    ];

    /**
     * @param  array<string, string>  $map
     */
    public static function label(mixed $state, array $map): string
    {
        $value = $state instanceof BackedEnum ? (string) $state->value : (string) $state;

        return $map[$value] ?? $value;
    }

    /** Cor do emblema por estado (cores semânticas do Filament). */
    public static function color(mixed $state): string
    {
        $value = $state instanceof BackedEnum ? (string) $state->value : (string) $state;

        return match ($value) {
            'completed', 'paid', 'approved', 'active', 'resolved' => 'success',
            'pending', 'pending_partner', 'awaiting_payment', 'open', 'in_progress' => 'warning',
            'rejected', 'cancelled', 'failed', 'expired', 'suspended' => 'danger',
            default => 'gray',
        };
    }
}
