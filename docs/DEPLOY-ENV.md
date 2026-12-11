# Éles konfiguráció (Lite profil, SSM Parameter Store)

Az éles app konfigurációja az SSM `/saas/monitoring/<KULCS>` paramétereiből épül (a `deploy-app.sh` írja a gép `.env` fájljává).
A nem titkos alapértékeket a `saas-platform-infra` Terraformja hozza létre; a **titkokat kézzel** kell felvenni (SecureString).
Az értékben nem lehet egyszeres idézőjel és sortörés.

## A Terraform adja (nem titkos; felülírható az SSM-ben)

`APP_ENV=production`, `APP_DEBUG=false`, `APP_DOMAIN`, `APP_URL`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `DB_CONNECTION`, `DB_HOST`, `DB_PORT`,
`DB_DATABASE`, `DB_USERNAME`, `DYNAMODB_CONNECTION=aws`, `DYNAMODB_TABLE_PREFIX`, `REDIS_HOST=redis`, `REDIS_PORT`, `REDIS_DB`, `REDIS_CACHE_DB`,
`REDIS_PREFIX=mon:`, `QUEUE_CONNECTION=redis`, `SESSION_DRIVER=redis`, `CACHE_STORE=redis`, `LOG_CHANNEL=stderr`, `APP_OUTBOUND_IP`.

## Kézzel felveendő (SecureString)

| Kulcs | Honnan |
|---|---|
| `APP_KEY` | `php artisan key:generate --show` (`base64:...`) |
| `DB_PASSWORD` | a `create-app-db.sh` hozza létre és menti |
| Levelezés: `MAIL_MAILER`, `MAIL_FROM_ADDRESS`, ... | SES (azonosított domain + éles hozzáférés) vagy SMTP; `MAIL_MAILER=log` élesen nem használható |
| Stripe: `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_*` | Stripe fiók (éles kulcsok) |
| `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` | Cloudflare Turnstile |
| `MONITORING_OUTBOUND_IPS` | a Terraform `host_public_ip` outputja (az `APP_OUTBOUND_IP` értéke); a nyilvános `/bot` oldal ezt mutatja |
| Egyéb (`MAIL_ERROR_ADDRESSES`, `APP_NAME`, ...) | a `.env.example` szerint |

## Kapcsolók

- `DEPLOY_CREATE_DYNAMODB_TABLES=true`: a deploy minden alkalommal lefuttatja a `dynamodb:create-tables` parancsot (idempotens). Az első deployhoz kell.
- `BEHIND_CLOUDFLARE=true`: csak akkor, ha a Caddy előtt Cloudflare áll (lásd a platform README ismert korlátait).

## Első deploy ellenőrzőlista

1. `terraform apply` (platform repó), SNS-feliratkozás megerősítve.
2. `create-app-db.sh monitoring` a gépen, titkok az SSM-ben, `DEPLOY_CREATE_DYNAMODB_TABLES=true`.
3. DNS A rekord az Elastic IP-re, SES azonosítás.
4. GitHub változók: `AWS_ACCOUNT_ID`, `AWS_REGION`, `HOST_INSTANCE_ID`.
5. Push a `production` ágra, a workflow végén `https://<domain>/up` és `/health/monitoring` ellenőrzése.
