{{--
    Márkajel (lekerekített teal négyzet, fehér pulzusvonal és borostyán "élő" pont): a navigáció "Főoldal"
    elemének ikonja, így a Főoldal link tölti be a logó szerepét (külön név-felirat nincs). Ugyanaz a jel,
    mint a public/favicon.svg.
--}}
<svg {{ $attributes->class(['app-brand-mark']) }} viewBox="0 0 64 64" aria-hidden="true" focusable="false">
    <defs>
        <linearGradient id="app-brand-gradient" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#14B8A6"/>
            <stop offset="1" stop-color="#0F766E"/>
        </linearGradient>
    </defs>
    <rect width="64" height="64" rx="14" fill="url(#app-brand-gradient)"/>
    <path fill="none" stroke="#fff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" d="M9 35h11l6-15 10 27 6-14h4"/>
    <circle cx="53" cy="33" r="4.5" fill="#FBBF24"/>
</svg>
