<?php

namespace App\Http\Requests;

use App\Models\Monitor;
use App\Models\MonitorCheck;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Egyedi ellenőrzés (MonitorCheck) létrehozása és szerkesztése. A cím mindig a monitor origin-jén marad, ezért
 * csak az útvonalat kérjük: perjellel kezdődik, nincs benne séma, host, szóköz és fragmentum.
 */
class MonitorCheckRequest extends FormRequest
{
    /**
     * Csak a monitor tulajdonosa: a névegyediség-ellenőrzés így nem szivárogtat ki idegen ellenőrzés-neveket.
     */
    public function authorize(): bool
    {
        $monitor = $this->route('monitor');

        return $monitor instanceof Monitor && $this->user()?->can('update', $monitor) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Monitor $monitor */
        $monitor = $this->route('monitor');
        $check = $this->route('check');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('monitor_checks', 'name')->where('monitor_id', $monitor->id)->ignore($check instanceof MonitorCheck ? $check->id : null)],
            'path' => ['required', 'string', 'max:1024', 'regex:#^/(?!/)[^\s\#]*$#'],
            'expected_status_min' => ['nullable', 'integer', 'between:100,599'],
            'expected_status_max' => ['nullable', 'integer', 'between:100,599', 'gte:expected_status_min'],
            'keyword' => ['nullable', 'string', 'max:255'],
            'timeout_seconds' => ['nullable', 'integer', 'between:3,15'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['path.regex' => __('monitoring.checks.path_invalid')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => mb_strtolower(__('monitoring.checks.name_label')),
            'path' => mb_strtolower(__('monitoring.checks.path_label')),
            'keyword' => mb_strtolower(__('monitoring.checks.keyword_label')),
            'timeout_seconds' => mb_strtolower(__('monitoring.checks.timeout_label')),
        ];
    }

    /**
     * A modell mezői: a nem megadott haladó beállítások az alapértékre állnak.
     *
     * @return array<string, mixed>
     */
    public function checkData(): array
    {
        $data = $this->validated();
        $keyword = trim((string) ($data['keyword'] ?? ''));

        return [
            'name' => trim($data['name']),
            'path' => $data['path'],
            'expected_status_min' => (int) ($data['expected_status_min'] ?? 200),
            'expected_status_max' => (int) ($data['expected_status_max'] ?? 299),
            'keyword' => $keyword === '' ? null : $keyword,
            'timeout_seconds' => (int) ($data['timeout_seconds'] ?? 10),
        ];
    }
}
