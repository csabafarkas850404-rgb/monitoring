{{--
    Márkajel (lekerekített rózsa négyzet fehér szívvel): a navigáció "Főoldal" elemének ikonja, így a Főoldal
    link tölti be a logó szerepét (külön név-felirat nincs). Ugyanaz a jel, mint a public/favicon.svg.
--}}
<svg {{ $attributes->class(['app-brand-mark']) }} viewBox="0 0 64 64" aria-hidden="true" focusable="false">
    <defs>
        <linearGradient id="app-brand-gradient" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#FB4A6F"/>
            <stop offset="1" stop-color="#E11D48"/>
        </linearGradient>
    </defs>
    <rect width="64" height="64" rx="16" fill="url(#app-brand-gradient)"/>
    <path fill="#fff" d="M32 47.5S15 38 15 25.8a8.9 8.9 0 0 1 17-3.7 8.9 8.9 0 0 1 17 3.7C49 38 32 47.5 32 47.5z"/>
</svg>
