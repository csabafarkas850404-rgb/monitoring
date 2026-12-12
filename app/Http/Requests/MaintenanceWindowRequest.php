<?php

namespace App\Http\Requests;

use App\Models\MaintenanceWindow;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Karbantartási ablak létrehozása. Az időpontokat a böngésző datetime-local mezője a felhasználó saját
 * időzónájában küldi (lásd User::displayTimezone()); az adatbázisba UTC-ben kerülnek (lásd startsAt()/endsAt()).
 */
class MaintenanceWindowRequest extends FormRequest
{
    /** A leghosszabb ablak (nap) és az egy felhasználónál egyszerre tárolható le nem járt ablakok száma. */
    public const int MAX_DAYS = 30;

    public const int MAX_OPEN_WINDOWS = 50;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:120'],
            'monitor_id' => ['nullable', 'integer', Rule::exists('monitors', 'id')->where('user_id', $this->user()?->id)->whereNull('deleted_at')],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i'],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['starts_at', 'ends_at'])) {
                return;
            }

            $starts = $this->startsAt();
            $ends = $this->endsAt();

            if ($ends <= $starts) {
                $validator->errors()->add('ends_at', __('monitoring.maintenance.error_order'));
            } elseif ($ends <= CarbonImmutable::now()) {
                $validator->errors()->add('ends_at', __('monitoring.maintenance.error_past'));
            } elseif ($starts->addDays(self::MAX_DAYS) < $ends) {
                $validator->errors()->add('ends_at', __('monitoring.maintenance.error_too_long', ['days' => self::MAX_DAYS]));
            } elseif (MaintenanceWindow::query()->where('user_id', $this->user()?->id)->where('ends_at', '>', now())->count() >= self::MAX_OPEN_WINDOWS) {
                $validator->errors()->add('starts_at', __('monitoring.maintenance.error_limit', ['limit' => self::MAX_OPEN_WINDOWS]));
            }
        }];
    }

    public function startsAt(): CarbonImmutable
    {
        return $this->utc((string) $this->input('starts_at'));
    }

    public function endsAt(): CarbonImmutable
    {
        return $this->utc((string) $this->input('ends_at'));
    }

    public function monitorId(): ?int
    {
        $id = $this->validated('monitor_id');

        return $id === null || $id === '' ? null : (int) $id;
    }

    private function utc(string $local): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d\TH:i', $local, $this->user()->displayTimezone())->utc();
    }
}
