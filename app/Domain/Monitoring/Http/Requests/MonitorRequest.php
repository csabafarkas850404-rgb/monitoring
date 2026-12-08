<?php

namespace App\Domain\Monitoring\Http\Requests;

use App\Domain\Monitoring\Enums\MonitorType;
use App\Domain\Monitoring\Rules\PublicHost;
use App\Domain\Monitoring\Rules\PublicUrl;
use App\Domain\Monitoring\Services\MonitorPlanLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Monitor létrehozása és szerkesztése. A típushoz nem tartozó mezők (pl. a host
 * URL-es típusnál) a validált adatból kimaradnak, a monitor rekordban pedig
 * nullázódnak (lásd validatedMonitorData()).
 */
class MonitorRequest extends FormRequest
{
    /**
     * Az összes létező ellenőrzési gyakoriság (mp); a felhasználónak a csomagja szerint ebből
     * csak a MonitorPlanLimits::allowedIntervals() választható.
     *
     * @var list<int>
     */
    public const array INTERVALS = [60, 180, 300];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $usesUrl = in_array($this->input('type'), [MonitorType::Http->value, MonitorType::Keyword->value], true);
        $isTcp = $this->input('type') === MonitorType::TcpPort->value;

        return [
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(MonitorType::class)],
            'url' => [Rule::requiredIf($usesUrl), 'nullable', 'string', 'max:2048', new PublicUrl],
            'keyword' => [Rule::requiredIf($this->input('type') === MonitorType::Keyword->value), 'nullable', 'string', 'max:255'],
            'host' => [Rule::requiredIf($isTcp), 'nullable', 'string', 'max:253', new PublicHost],
            'port' => [Rule::requiredIf($isTcp), 'nullable', 'integer', 'between:1,65535'],
            'method' => ['nullable', Rule::in(['GET', 'HEAD'])],
            'check_interval_seconds' => ['required', 'integer', Rule::in(app(MonitorPlanLimits::class)->allowedIntervals($this->user()))],
            'timeout_seconds' => ['nullable', 'integer', 'between:3,30'],
            'expected_status_min' => ['nullable', 'integer', 'between:100,599'],
            'expected_status_max' => ['nullable', 'integer', 'between:100,599', 'gte:expected_status_min'],
            'group_name' => ['nullable', 'string', 'max:100'],
            'alert_channel_ids' => ['nullable', 'array'],
            'alert_channel_ids.*' => ['integer', Rule::exists('alert_channels', 'id')->where('user_id', $this->user()?->id)],
        ];
    }

    /**
     * Csoport csak ügynökségi csomaggal (Premium/Platinum) rendelhető a monitorhoz.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->groupName() !== null && ! app(MonitorPlanLimits::class)->plan($this->user())->hasAgencyFeatures()) {
                $validator->errors()->add('group_name', __('monitoring.groups.upgrade_required'));
            }
        }];
    }

    /**
     * Az ügyfélcsoport neve (üres: nincs csoport).
     */
    public function groupName(): ?string
    {
        $name = trim((string) $this->input('group_name', ''));

        return $name === '' ? null : $name;
    }

    /**
     * A monitorhoz rendelt csatornák azonosítói (csak a user saját csatornái).
     *
     * @return list<int>
     */
    public function alertChannelIds(): array
    {
        return array_values(array_unique(array_map('intval', (array) $this->validated('alert_channel_ids', []))));
    }

    /**
     * A monitor rekord mezői: a típushoz nem tartozó mezők null-ra, a nem megadott
     * haladó beállítások az alapértékre állnak.
     *
     * @return array<string, mixed>
     */
    public function validatedMonitorData(): array
    {
        $data = $this->validated();
        $type = MonitorType::from($data['type']);

        return [
            'name' => $data['name'],
            'type' => $type,
            'url' => $type->usesUrl() ? $data['url'] : null,
            'keyword' => $type === MonitorType::Keyword ? $data['keyword'] : null,
            'host' => $type === MonitorType::TcpPort ? strtolower($data['host']) : null,
            'port' => $type === MonitorType::TcpPort ? (int) $data['port'] : null,
            'method' => $type->usesUrl() ? ($data['method'] ?? 'GET') : 'GET',
            'check_interval_seconds' => (int) $data['check_interval_seconds'],
            'timeout_seconds' => (int) ($data['timeout_seconds'] ?? 10),
            'expected_status_min' => (int) ($data['expected_status_min'] ?? 200),
            'expected_status_max' => (int) ($data['expected_status_max'] ?? 399),
        ];
    }
}
