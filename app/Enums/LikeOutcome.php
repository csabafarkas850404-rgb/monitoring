<?php

namespace App\Enums;

/**
 * Egy Felfedezésben leadott lájk eredménye - lásd MatchesService::likeUser().
 */
enum LikeOutcome
{
    /** A lájk rögzítve, a másik fél még nem viszonozta. */
    case Liked;

    /** A másik fél már lájkolta a usert: a match létrejött (vagy már létezett). */
    case Matched;
}
