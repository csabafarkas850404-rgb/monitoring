<?php

namespace App\DTOs;

use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;

/**
 * Egy RefundPolicy kimenete. A ruleCode a lényeg: ez kerül a refunds
 * tábla rule_code oszlopába (lásd subscription_refund_consumer_law_EU_US_2026.md
 * 10. szakasz) - support és jogi felülvizsgálat ebből tudja utólag
 * visszakeresni, PONTOSAN melyik szabály alapján számolt a rendszer,
 * nem csak azt, hogy "prorata volt".
 */
final class RefundDecision
{
    public function __construct(
        public readonly bool $eligible,
        public readonly int $amountMinor,
        public readonly string $currency,
        public readonly RefundReason $reason,
        public readonly RefundRuleCode $ruleCode,
        public readonly ?string $explanation = null,
    ) {}

    public function toArray(): array
    {
        return [
            'eligible' => $this->eligible,
            'amount_minor' => $this->amountMinor,
            'currency' => $this->currency,
            'reason' => $this->reason->value,
            'rule_code' => $this->ruleCode->value,
            'explanation' => $this->explanation,
        ];
    }
}
