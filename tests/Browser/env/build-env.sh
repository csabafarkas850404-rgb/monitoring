#!/usr/bin/env bash
#
# A Dusk böngészőtesztek env-fájlját állítja össze: a mindig naprakész
# .env.example-t veszi alapul, és a megadott eltérés-fájlok (KEY=érték
# sorok) értékeivel felülírja/kiegészíti. Így egy .env.example-be felvett új
# kulcs automatikusan bekerül (a korábbi, kézzel vezetett .env.dusk.local
# rendszeresen lemaradt tőle). A kimenet meglévő APP_KEY-ét megtartja.
#
#   tests/Browser/env/build-env.sh .env.dusk.local tests/Browser/env/local.env
#   tests/Browser/env/build-env.sh .env tests/Browser/env/ci.env
set -euo pipefail

if [ "$#" -lt 2 ]; then
    echo "Használat: $0 <kimeneti env-fájl> <eltérés-fájl>..." >&2
    exit 1
fi

output="$1"
shift
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
tmp="$(mktemp)"

existing_key=""
if [ -f "$output" ]; then
    existing_key="$(grep -E '^APP_KEY=.+' "$output" | tail -n 1 | cut -d= -f2- || true)"
fi

cp "$root/.env.example" "$tmp"

set_value() {
    local key="$1" line="$2"
    if grep -qE "^${key}=" "$tmp"; then
        # Minden előfordulást cserél: a phpdotenv egy fájlon belül az
        # utolsó értéket veszi figyelembe.
        KEY="$key" LINE="$line" awk '$0 ~ "^"ENVIRON["KEY"]"=" { print ENVIRON["LINE"]; next } { print }' "$tmp" > "$tmp.new"
        mv "$tmp.new" "$tmp"
    else
        printf '%s\n' "$line" >> "$tmp"
    fi
}

for overrides in "$@"; do
    while IFS= read -r line || [ -n "$line" ]; do
        [[ "$line" =~ ^([A-Z0-9_]+)= ]] || continue
        set_value "${BASH_REMATCH[1]}" "$line"
    done < "$overrides"
done

# A felülíró fájlokban használható helyettesítők: @APP_SLUG@ (kebab) és
# @APP_SLUG_SNAKE@ (snake_case). Forrás: APP_SLUG környezeti változó, különben
# a projekt .env-je (ha nem a kimenet maga), különben az összeállított fájl
# (.env.example alapértéke: monitoring).
slug="${APP_SLUG:-}"
if [ -z "$slug" ] && [ -f "$root/.env" ] && [ "$(cd "$(dirname "$output")" && pwd)/$(basename "$output")" != "$root/.env" ]; then
    slug="$(grep -E '^APP_SLUG=' "$root/.env" | tail -n 1 | cut -d= -f2- | tr -d "\"' \r" || true)"
fi
if [ -z "$slug" ]; then
    slug="$(grep -E '^APP_SLUG=' "$tmp" | tail -n 1 | cut -d= -f2- | tr -d "\"' \r" || true)"
fi
slug="${slug:-monitoring}"
set_value APP_SLUG "APP_SLUG=${slug}"
sed -i -e "s/@APP_SLUG_SNAKE@/${slug//-/_}/g" -e "s/@APP_SLUG@/${slug}/g" "$tmp"

if [ -n "$existing_key" ]; then
    set_value APP_KEY "APP_KEY=${existing_key}"
elif ! grep -qE '^APP_KEY=.+' "$tmp"; then
    set_value APP_KEY "APP_KEY=base64:$(openssl rand -base64 32)"
fi

mv "$tmp" "$output"
echo "Kész: $output"
