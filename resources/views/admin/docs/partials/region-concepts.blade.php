{{-- A kétféle régió-fogalom (databases). --}}
<ul>
    <li><strong><code>UserRegion.region_code</code></strong> (<code>region-guard.region</code>): melyik adatközpont szolgálta ki legutóbb a usert (utazással változik, az "impossible travel" cooldown védi). Ez alapján megy a <strong>Redis</strong> cross-region routing.</li>
    <li><strong><code>users.default_region_code</code></strong>: jogi/compliance régió (ország-alapú, stabil; az <code>App\Models\UserRegion</code>-től független fogalom). Ez alapján dől el a jogi dokumentumok és elfogadások régiója; egy user utazása nem változtatja meg.</li>
</ul>
