<?php

namespace App\Console\Commands;

use App\Contracts\VatNumberVerifier;
use App\Enums\BillingCustomerType;
use App\Enums\VatVerification;
use App\Models\BillingAccount;
use App\Notifications\VatNumberRevokedNotification;
use App\Services\TaxNumberValidator;
use Illuminate\Console\Command;
use Stripe\Exception\ApiErrorException;

/**
 * Naponta fut: a fordított adózást adó, VIES-sel megerősített EU-s közösségi adószámokat időszakosan (alapból
 * 30 naponként, invoicing.vat_reverify_days) újraellenőrzi, mert a Stripe megújító számlái a mi közreműködésünk
 * nélkül készülnek, és egy megszűnt adószámra nem járhat fordított adózás. Érvényes: a megerősítés ideje
 * frissül. Érvénytelen: a fordított adózás megszűnik (a Stripe tax ID is lekerül, a következő számla ÁFÁ-s),
 * a vevő e-mailt kap. A VIES kiesése nem változtat semmin: a szám stale marad, és holnap újra próbáljuk.
 */
class ReverifyVatNumbersCommand extends Command
{
    protected $signature = 'billing:reverify-vat';

    protected $description = 'A megerősített EU-s közösségi adószámok időszakos újraellenőrzése (VIES); érvénytelennél a fordított adózás megszűnik.';

    public function handle(VatNumberVerifier $verifier, TaxNumberValidator $validator): int
    {
        $counts = ['valid' => 0, 'invalid' => 0, 'unavailable' => 0];

        BillingAccount::query()
            ->with('user')
            ->where('customer_type', BillingCustomerType::Company->value)
            ->whereNotNull('vat_verified_at')
            ->where('vat_verified_at', '<', now()->subDays((int) config('invoicing.vat_reverify_days')))
            ->chunkById(100, function ($accounts) use ($verifier, $validator, &$counts): void {
                foreach ($accounts as $account) {
                    $country = (string) $account->billing_address?->countryCode;

                    if (! $account->isReverseCharge() || $country === 'HU') {
                        continue;
                    }

                    [$prefix, $number] = $validator->splitEuVat($country, (string) $account->tax_number);
                    $result = $verifier->verify($prefix, $number);
                    $counts[$result->value]++;

                    match ($result) {
                        VatVerification::Valid => $account->forceFill(['vat_verified_at' => now()])->save(),
                        VatVerification::Invalid => $this->revoke($account),
                        VatVerification::Unavailable => null,
                    };
                }
            });

        $this->info("Újraellenőrzés: {$counts['valid']} érvényes, {$counts['invalid']} érvénytelen (fordított adózás megszűnt), {$counts['unavailable']} nem elérhető.");

        return self::SUCCESS;
    }

    private function revoke(BillingAccount $account): void
    {
        $account->forceFill(['vat_verified_at' => null])->save();

        $user = $account->user;

        if ($user === null) {
            return;
        }

        try {
            $user->syncStripeTaxId();
        } catch (ApiErrorException $e) {
            report($e);
        }

        $user->notify(new VatNumberRevokedNotification((string) $account->tax_number));
    }
}
