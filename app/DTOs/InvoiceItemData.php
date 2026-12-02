<?php

namespace App\DTOs;

final class InvoiceItemData
{
    /**
     * @param  int  $unitPrice  legkisebb pénznemegységben (pl. fillér HUF esetén, vagy a
     *                          providernél szokásos egész egység - lásd Invoice::$currency)
     * @param  'net'|'gross'  $unitPriceType
     */
    public function __construct(
        public readonly string $name,
        public readonly float $quantity,
        public readonly string $unit,
        public readonly int $unitPrice,
        public readonly string $unitPriceType,
        public readonly TaxData $tax,
        public readonly ?string $comment = null,
    ) {}
}
