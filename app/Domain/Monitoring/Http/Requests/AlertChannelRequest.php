<?php

namespace App\Domain\Monitoring\Http\Requests;

use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Rules\PublicUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Új riasztási csatorna típusfüggő mezőkkel: e-mail cím, Slack/Discord/webhook URL,
 * Telegramnál csak név (a csevegést utólag kötjük össze). Egy cím/URL felhasználónként
 * egyszer vehető fel (a célok titkosítva tárolódnak, ezért a duplikátumot a kicsomagolt
 * értékeken ellenőrizzük, nem adatbázis-megszorítással).
 */
class AlertChannelRequest extends FormRequest
{
    private const string SLACK_PATTERN = '#^https://hooks\\.slack\\.com/(services|workflows|triggers)/[A-Za-z0-9/_-]+$#';

    private const string DISCORD_PATTERN = '#^https://(discord|discordapp)\\.com/api/webhooks/\\d+/[A-Za-z0-9_-]+$#';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Típus nélküli kérés (régebbi kliens) e-mail csatornának számít.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('type')) {
            $this->merge(['type' => AlertChannelType::Email->value]);
        }
    }

    public function channelType(): AlertChannelType
    {
        return AlertChannelType::tryFrom((string) $this->input('type')) ?? AlertChannelType::Email;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = $this->channelType();

        return [
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_map(fn (AlertChannelType $t): string => $t->value, AlertChannelType::selectableFor($this->user())))],
            'address' => $type === AlertChannelType::Email ? ['required', 'string', 'email:rfc', 'max:254'] : ['nullable'],
            'webhook_url' => match ($type) {
                AlertChannelType::Slack => ['required', 'string', 'max:2048', 'regex:'.self::SLACK_PATTERN],
                AlertChannelType::Discord => ['required', 'string', 'max:2048', 'regex:'.self::DISCORD_PATTERN],
                AlertChannelType::Webhook => ['required', 'string', 'max:2048', new PublicUrl],
                default => ['nullable'],
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'webhook_url.regex' => $this->channelType() === AlertChannelType::Slack ? __('monitoring.channels.slack_url_invalid') : __('monitoring.channels.discord_url_invalid'),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $field = $this->channelType() === AlertChannelType::Email ? 'address' : 'webhook_url';

            if ($validator->errors()->has($field) || $this->channelType() === AlertChannelType::Telegram) {
                return;
            }

            $identity = $this->identity();
            $taken = AlertChannel::query()
                ->where('user_id', $this->user()->id)
                ->where('type', $this->channelType()->value)
                ->get()
                ->contains(fn (AlertChannel $channel): bool => strtolower((string) ($channel->config['address'] ?? $channel->config['webhook_url'] ?? '')) === $identity);

            if ($taken) {
                $validator->errors()->add($field, __('monitoring.channels.address_taken'));
            }
        }];
    }

    public function normalizedAddress(): string
    {
        return strtolower(trim((string) $this->input('address')));
    }

    /**
     * Az új csatorna beállításai a típus szerint (webhooknál generált titkos kulccsal, Telegramnál összekötő kóddal).
     *
     * @return array<string, mixed>
     */
    public function channelConfig(): array
    {
        return match ($this->channelType()) {
            AlertChannelType::Email => ['address' => $this->normalizedAddress()],
            AlertChannelType::Slack, AlertChannelType::Discord => ['webhook_url' => trim((string) $this->input('webhook_url'))],
            AlertChannelType::Webhook => ['webhook_url' => trim((string) $this->input('webhook_url')), 'secret' => Str::random(40)],
            default => $this->telegramLinkConfig(),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function telegramLinkConfigFor(): array
    {
        return [
            'link_code' => Str::upper(Str::random(8)),
            'link_code_expires_at' => now()->addHours((int) config('monitoring.telegram.link_code_ttl_hours'))->timestamp,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function telegramLinkConfig(): array
    {
        return self::telegramLinkConfigFor();
    }

    private function identity(): string
    {
        return $this->channelType() === AlertChannelType::Email ? $this->normalizedAddress() : strtolower(trim((string) $this->input('webhook_url')));
    }
}
