<?php

namespace App\Services\Delivery;

use App\Enums\PricingRuleStatus;
use App\Exceptions\ApiException;
use App\Models\DeliveryPricingRule;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Ciclo de vida das regras de tarifa: rascunho → publicada (imutável).
 * Para mudar valores cria-se um novo rascunho, a partir da regra activa.
 */
class PricingRuleService
{
    /** Campos de valores que um rascunho aceita. */
    public const VALUE_FIELDS = [
        'base_fee_minor', 'per_km_minor', 'distance_factor_bps',
        'min_fee_minor', 'max_fee_minor', 'courier_share_bps', 'notes',
    ];

    private const VERSION_LOCK = 4_120_001;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * A regra em vigor num instante: a publicada com `valid_from` mais recente
     * que já começou. Sem regra, devolve nulo e a cotação recusa.
     */
    public function activeAt(?CarbonInterface $at = null): ?DeliveryPricingRule
    {
        return DeliveryPricingRule::query()
            ->where('status', PricingRuleStatus::Published->value)
            ->where('valid_from', '<=', $at ?? now())
            ->orderByDesc('valid_from')
            ->orderByDesc('version')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function createDraft(array $values, User $actor): DeliveryPricingRule
    {
        return DB::transaction(function () use ($values, $actor): DeliveryPricingRule {
            // Serializa a atribuição do número de versão (a restrição única é a rede de segurança).
            if (DB::getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(?)', [self::VERSION_LOCK]);
            }

            $rule = new DeliveryPricingRule;
            $rule->fill(array_intersect_key($values, array_flip(self::VALUE_FIELDS)));
            $rule->version = (int) DeliveryPricingRule::query()->max('version') + 1;
            $rule->status = PricingRuleStatus::Draft;
            $rule->currency = 'MZN';
            $rule->created_by = $actor->id;
            $rule->save();

            $this->audit->record('pricing_rule.draft_created', $rule, [], $this->snapshot($rule), $actor);

            return $rule;
        });
    }

    /**
     * Novo rascunho com os valores da regra activa, para o operador só mudar o que quer.
     */
    public function draftFromActive(User $actor): DeliveryPricingRule
    {
        $active = $this->activeAt();

        return $this->createDraft($active?->only(self::VALUE_FIELDS) ?? [], $actor);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function updateDraft(DeliveryPricingRule $rule, array $values, User $actor): DeliveryPricingRule
    {
        $this->assertDraft($rule);

        return DB::transaction(function () use ($rule, $values, $actor): DeliveryPricingRule {
            $before = $this->snapshot($rule);
            $rule->fill(array_intersect_key($values, array_flip(self::VALUE_FIELDS)))->save();
            $this->audit->record('pricing_rule.draft_updated', $rule, $before, $this->snapshot($rule), $actor);

            return $rule;
        });
    }

    public function publish(DeliveryPricingRule $rule, User $actor, ?CarbonInterface $validFrom = null): DeliveryPricingRule
    {
        $this->assertDraft($rule);

        return DB::transaction(function () use ($rule, $actor, $validFrom): DeliveryPricingRule {
            $validFrom ??= now();

            $latest = DeliveryPricingRule::query()
                ->where('status', PricingRuleStatus::Published->value)
                ->max('valid_from');

            // O histórico não se reescreve: uma regra nova não pode começar antes da última.
            if ($latest !== null && $validFrom->lt($latest)) {
                throw new ApiException(
                    'pricing_rule_date_invalid',
                    'A nova regra tem de começar depois da última regra publicada.',
                    422,
                );
            }

            $before = $this->snapshot($rule);

            $rule->forceFill([
                'status' => PricingRuleStatus::Published,
                'valid_from' => $validFrom,
                'published_at' => now(),
                'published_by' => $actor->id,
            ])->save();

            $this->audit->record('pricing_rule.published', $rule, $before, $this->snapshot($rule), $actor);

            return $rule;
        });
    }

    public function deleteDraft(DeliveryPricingRule $rule, User $actor): void
    {
        $this->assertDraft($rule);

        DB::transaction(function () use ($rule, $actor): void {
            $this->audit->record('pricing_rule.draft_deleted', $rule, $this->snapshot($rule), [], $actor);
            $rule->delete();
        });
    }

    private function assertDraft(DeliveryPricingRule $rule): void
    {
        if ($rule->isPublished()) {
            throw new ApiException(
                'pricing_rule_published',
                'Uma regra publicada não se altera. Crie uma nova versão.',
                409,
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(DeliveryPricingRule $rule): array
    {
        return $rule->only([
            'version', 'status', 'base_fee_minor', 'per_km_minor', 'distance_factor_bps',
            'min_fee_minor', 'max_fee_minor', 'courier_share_bps', 'valid_from',
        ]);
    }
}
