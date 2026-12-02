<?php

namespace App\Contracts;

use App\DTOs\RefundContext;
use App\DTOs\RefundDecision;

interface RefundPolicy
{
    public function calculate(RefundContext $context): RefundDecision;
}
