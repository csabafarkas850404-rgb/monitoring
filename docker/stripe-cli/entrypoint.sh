#!/bin/sh
# A Stripe CLI webhook signing secret-je STABIL - ugyanaz az API key-hez
# (STRIPE_SECRET) mindig ugyanazt a whsec_... értéket adja, akárhányszor
# kéred le (lásd https://github.com/stripe/stripe-cli/issues/475: "the
# signing secret remains the same across multiple invocations"). Ez teszi
# lehetővé, hogy induláskor a `--print-secret`-tel egy gyors, forward-olás
# nélküli hívással lekérjük, és automatikusan beírjuk a projekt gyökér
# .env-jébe (ami ide van bemountolva) - így nem kell a konténer logjából
# kézzel átmásolni a STRIPE_WEBHOOK_SECRET-et.
set -eu

ENV_FILE="/app/.env"

if [ ! -f "$ENV_FILE" ]; then
    echo "HIBA: $ENV_FILE nem letezik a konteinerben - masold le a .env.example-t .env-nek a projekt gyokereben, majd inditsd ujra ezt a konteinert." >&2
    exit 1
fi

if [ -z "${STRIPE_SECRET:-}" ]; then
    echo "HIBA: a STRIPE_SECRET env valtozo ures - toltsd ki a .env-ben (Stripe Dashboard > Developers > API keys, teszt mod sk_test_...)." >&2
    exit 1
fi

SECRET=$(stripe listen --api-key "$STRIPE_SECRET" --print-secret)

if [ -z "$SECRET" ]; then
    echo "HIBA: nem sikerult lekerni a webhook signing secretet - ellenorizd, hogy a STRIPE_SECRET ervenyes teszt-mod API kulcs-e." >&2
    exit 1
fi

if grep -q '^STRIPE_WEBHOOK_SECRET=' "$ENV_FILE"; then
    sed -i "s|^STRIPE_WEBHOOK_SECRET=.*|STRIPE_WEBHOOK_SECRET=${SECRET}|" "$ENV_FILE"
else
    printf '\nSTRIPE_WEBHOOK_SECRET=%s\n' "$SECRET" >> "$ENV_FILE"
fi

echo "STRIPE_WEBHOOK_SECRET frissitve a .env-ben (${SECRET})."

# A stripe-cli 1.52+ mar nem tovabbit alapbol minden esemenyt, kotelezo
# megadni --events/--all-snapshot/--all-thin kapcsolot - az --all-snapshot a
# korabbi alapertelmezett viselkedes (minden v1 esemeny). A regebbi
# (pl. 1.50.x) verziok ezt a kapcsolot nem ismerik ("unknown flag"), es
# alapbol is mindent tovabbitanak, ezert csak akkor adjuk at, ha a
# telepitett stripe-cli tamogatja - a `stripe/stripe-cli:latest` image
# lokalisan cache-elt, regebbi peldanya is mukodjon.
EXTRA_FLAGS=""
if stripe listen --help 2>&1 | grep -q -- '--all-snapshot'; then
    EXTRA_FLAGS="--all-snapshot"
fi

# shellcheck disable=SC2086
exec stripe listen --api-key "$STRIPE_SECRET" $EXTRA_FLAGS --forward-to http://monitoring-nginx:80/stripe/webhook
