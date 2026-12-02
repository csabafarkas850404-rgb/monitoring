<?php

namespace App\Support;

/**
 * Standard újrapróbálkozási várakozási idők (másodpercben) queue Job-ok
 * backoff() metódusához - két, a repóban ismétlődően előforduló hosszúság:
 * STANDARD a hosszabb, több próbálkozást engedő (pl. Stripe/számlázási
 * job-ok), SHORT a rövidebb, gyorsabban kifutó (pl. belső, saját
 * infrastruktúrát hívó job-ok).
 */
class JobBackoff
{
    /** @var list<int> */
    public const array STANDARD = [10, 30, 120, 600, 1800, 3600, 10800, 21600];

    /** @var list<int> */
    public const array SHORT = [10, 30, 120, 600, 1800];
}
