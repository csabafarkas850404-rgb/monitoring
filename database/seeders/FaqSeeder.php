<?php

namespace Database\Seeders;

use App\Enums\SubscriptionPlan;
use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Services\RefundPolicies\EuWithdrawalRefundPolicy;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A GYIK (App\Models\FaqCategory/FaqItem) teljes induló tartalma az app
 * minden nem-admin aloldalához, az összes támogatott nyelven
 * (config('language-selector.locales')).
 *
 * A szövegek nyelvenként a database/seeders/faq/{locale}.php fájlokban
 * vannak; a kategóriák és a kérdések sorrendjét a magyar mesterpéldány
 * (hu.php) adja, a többi nyelvi fájlnak ugyanezeket a kulcsokat kell
 * tartalmaznia (lásd Tests\Feature\FaqSeederTest). A szövegekben lévő
 * ":placeholder" értékeket (keretek, lejáratok, sugár stb.) seedeléskor a
 * futáskori konfigurációból töltjük ki, hogy a válaszok az adott környezet
 * tényleges beállításait mutassák.
 *
 * Csak üres GYIK-táblákba seedel: meglévő (akár adminból szerkesztett)
 * tartalmat sosem ír felül. A seeder NEM publikál - a publikus oldal
 * publikálás nélkül is a DB-ből olvas (lásd App\Services\FaqContentService),
 * az S3-ra az admin felület (/admin/faq) "Publikálás" gombja teszi ki.
 */
class FaqSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Nem bejelentkezett user csak ezeket a kategóriákat választhatja a
     * hibabejelentőben - lásd FaqCategory::allowedKeysFor().
     *
     * @var list<string>
     */
    private const array GUEST_REPORTABLE_KEYS = ['registration', 'activation', 'login'];

    private const string MASTER_LOCALE = 'hu';

    /**
     * Az oldalakat megnevező kiemelések (pl. <strong>„Fiókom”</strong>) a
     * válaszokban az adott oldalra mutató linkké válnak - lásd
     * linkPageNames(). A kulcs a route neve, az érték azok a fordítási
     * kulcsok, amelyekkel a felület az oldalt (menüpontot, gombot) feliratozza;
     * így a link szövege mindig pontosan a felületen látható név.
     *
     * @var array<string, list<string>>
     */
    private const array PAGE_LINKS = [
        'account.edit' => ['account.title'],
        'account.blocked-users' => ['account.blocked_users_title', 'account.blocked_users_manage_button'],
        'profile.edit' => ['profile.nav_label'],
        'notifications.index' => ['notifications.nav_label'],
        'discover.index' => ['discover.nav_label'],
        'matches.index' => ['matches.nav_label'],
        'chat.index' => ['chat.title'],
        'qr.confirm' => ['common.invite_qr'],
        'subscription.index' => ['subscription.title'],
        'payment.choose' => ['subscription.change_plan_button', 'account.manual_location_upsell_button'],
        'payment.history' => ['payment.history_title'],
        'billing.edit' => ['billing.title'],
        'billing.invoices' => ['billing.my_invoices'],
        'support.report.index' => ['support.nav_label'],
        'support.tickets.index' => ['support.my_tickets_nav_label'],
        'error-reporter.subscriptions.index' => ['error-reporter.user_dashboard_title'],
        'legal-compliance::documents' => ['legal-compliance.footer_link'],
        'legal-compliance::history' => ['legal-compliance.my_acceptances_title', 'account.legal_history_button'],
        'impressum.index' => ['impressum.nav_label'],
        'login' => ['auth.Login'],
        'register' => ['auth.Register'],
        'password.request' => ['auth.forgot_password'],
        'login.link' => ['auth.login_link.login_button'],
    ];

    /**
     * A szövegekben nyelvenként használt idézőjelek (a kiemelt felületi
     * nevek ezek közt szerepelnek, lásd database/seeders/faq/*.php).
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const array QUOTES = [
        'hu' => ['„', '”'],
        'en' => ['“', '”'],
        'de' => ['„', '“'],
        'fr' => ['« ', ' »'],
        'es' => ['«', '»'],
        'ar' => ['«', '»'],
    ];

    public function run(): void
    {
        if (FaqCategory::query()->exists()) {
            $this->command?->warn('A GYIK-táblák nem üresek, a FaqSeeder nem írja felül a meglévő tartalmat.');

            return;
        }

        $translations = $this->loadTranslations();
        $placeholders = $this->placeholders();

        DB::transaction(function () use ($translations, $placeholders): void {
            $categoryOrder = 0;

            foreach ($translations[self::MASTER_LOCALE] as $categoryKey => $masterCategory) {
                $category = FaqCategory::create([
                    'key' => $categoryKey,
                    'title' => $this->translatedField($translations, $placeholders, fn (array $content) => $content[$categoryKey]['title']),
                    'guest_reportable' => in_array($categoryKey, self::GUEST_REPORTABLE_KEYS, true),
                    'sort_order' => $categoryOrder++,
                ]);

                $itemOrder = 0;

                foreach (array_keys($masterCategory['items']) as $itemKey) {
                    FaqItem::create([
                        'faq_category_id' => $category->id,
                        'question' => $this->translatedField($translations, $placeholders, fn (array $content) => $content[$categoryKey]['items'][$itemKey]['question']),
                        'answer' => $this->linkPageNames($this->translatedField($translations, $placeholders, fn (array $content) => $content[$categoryKey]['items'][$itemKey]['answer'])),
                        'sort_order' => $itemOrder++,
                    ]);
                }
            }
        });

        // A publikus oldal (DB fallback) addig a seedelés előtti, cache-elt
        // (üres) tartalmat mutatná, amíg a cache le nem jár.
        Cache::forget(config('support.faq.cache_key'));
    }

    /**
     * @return array<string, array<string, array{title: string, items: array<string, array{question: string, answer: string}>}>> locale => tartalom
     */
    public function loadTranslations(): array
    {
        $translations = [];

        foreach (config('language-selector.locales') as $locale) {
            $path = database_path("seeders/faq/{$locale}.php");

            if (! is_file($path)) {
                throw new RuntimeException("Hiányzó GYIK-fordítás: {$path}");
            }

            $translations[$locale] = require $path;
        }

        return $translations;
    }

    /**
     * A szövegekben szereplő ":placeholder" értékek - a hozzájuk tartozó
     * konfigurációval/enummal együtt itt a teljes lista, ugyanazokból a
     * forrásokból, amelyekből az app maga is dolgozik.
     *
     * @return array<string, string>
     */
    public function placeholders(): array
    {
        $values = [
            'radius_km' => config('location.discover_radius_km'),
            'location_interval_minutes' => config('location.min_update_interval_minutes'),
            'location_max_age_days' => config('location.discover_max_location_age_days'),
            'discover_max_candidates' => config('location.discover_max_candidates'),
            'like_ttl_days' => config('likes.ttl_days'),
            'notification_ttl_days' => config('notifications.ttl_days'),
            'max_listed_matches' => config('chat.max_listed_matches'),
            'chat_ttl_minutes' => intdiv((int) config('chat.message_ttl_seconds'), 60),
            'push_coalesce_seconds' => config('chat.push_coalesce_seconds'),
            'limit_free' => SubscriptionPlan::Free->monthlyLikeLimit(),
            'limit_standard' => SubscriptionPlan::Standard->monthlyLikeLimit(),
            'limit_premium' => SubscriptionPlan::Premium->monthlyLikeLimit(),
            'qr_daily_free' => SubscriptionPlan::Free->dailyQrInvitationLimit(),
            'qr_daily_standard' => SubscriptionPlan::Standard->dailyQrInvitationLimit(),
            'qr_daily_premium' => SubscriptionPlan::Premium->dailyQrInvitationLimit(),
            'qr_daily_platinum' => SubscriptionPlan::Platinum->dailyQrInvitationLimit(),
            'qr_monthly_free' => SubscriptionPlan::Free->monthlyQrInvitationLimit(),
            'qr_monthly_standard' => SubscriptionPlan::Standard->monthlyQrInvitationLimit(),
            'qr_monthly_premium' => SubscriptionPlan::Premium->monthlyQrInvitationLimit(),
            'min_age' => config('adult-age.default'),
            'session_minutes' => config('session.lifetime'),
            'verify_link_minutes' => config('auth.verification.expire'),
            'reset_link_minutes' => config('auth.passwords.users.expire'),
            'login_link_minutes' => config('login.email_link.ttl_minutes'),
            'login_link_resend_seconds' => config('login.email_link.resend_seconds'),
            'sms_code_minutes' => config('login.sms.ttl_minutes'),
            'sms_resend_seconds' => config('login.sms.resend_seconds'),
            'sms_daily_limit' => config('login.sms.daily_limit_per_phone'),
            'confirm_code_minutes' => config('login.confirm_code.ttl_minutes'),
            'confirm_lockout_minutes' => config('login.confirm_code.lockout_minutes'),
            'reconfirm_minutes' => intdiv((int) config('auth.password_timeout'), 60),
            'evidence_limit' => config('moderation.evidence_snapshot_limit'),
            'auto_restrict_reporters' => config('moderation.auto_restrict_threshold'),
            'auto_restrict_days' => config('moderation.auto_restrict_window_days'),
            'suspension_cancel_days' => config('moderation.suspension_cancel_after_days'),
            'abuse_retention_months' => config('abuse-blocklist.retention_months'),
            'withdrawal_days' => EuWithdrawalRefundPolicy::WITHDRAWAL_WINDOW_DAYS,
            'region_cooldown_minutes' => config('region-guard.cooldown_minutes'),
            'ai_questions_before_email' => config('support.min_questions_before_email_option'),
        ];

        $placeholders = [];

        foreach ($values as $name => $value) {
            $placeholders[':'.$name] = (string) $value;
        }

        return $placeholders;
    }

    /**
     * Az oldalnevek kiemelését (idézőjelben vagy anélkül, pl.
     * <strong>„Fiókom”</strong>, <strong>Felfedezés</strong>) az oldalra mutató
     * relatív linkbe csomagolja - a route-ok változásakor egy újraseedelés a
     * linkeket is követi.
     *
     * @param  array<string, string>  $answers  locale => válasz
     * @return array<string, string>
     */
    public function linkPageNames(array $answers): array
    {
        foreach ($answers as $locale => $answer) {
            [$open, $close] = self::QUOTES[$locale] ?? ['"', '"'];
            $replacements = [];

            foreach (self::PAGE_LINKS as $routeName => $labelKeys) {
                $href = route($routeName, [], false);

                foreach ($labelKeys as $labelKey) {
                    $label = trans($labelKey, [], $locale);

                    foreach (["<strong>{$open}{$label}{$close}</strong>", "<strong>{$label}</strong>"] as $emphasis) {
                        $replacements[$emphasis] = '<a href="'.$href.'">'.$emphasis.'</a>';
                    }
                }
            }

            $answers[$locale] = strtr($answer, $replacements);
        }

        return $answers;
    }

    /**
     * @param  array<string, array<string, mixed>>  $translations
     * @param  array<string, string>  $placeholders
     * @param  callable(array<string, mixed>): string  $pick  egy nyelv tartalmából kiválasztja a mezőt
     * @return array<string, string> locale => szöveg
     */
    private function translatedField(array $translations, array $placeholders, callable $pick): array
    {
        $values = [];

        foreach ($translations as $locale => $content) {
            $values[$locale] = strtr($pick($content), $placeholders);
        }

        return $values;
    }
}
