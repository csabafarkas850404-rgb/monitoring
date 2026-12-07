<?php

namespace App\Domain\Monitoring\Http\Requests;

use App\Domain\Monitoring\Models\StatusPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Státuszoldal létrehozása és szerkesztése. A monitorok kiválasztása
 * ("monitors": id-k) mellett az id szerinti megjelenített név és sorrend
 * ("display_name", "sort_order"). A custom domain és a márkajelzés csomagfüggő
 * funkció (ROADMAP 3.3 / 4.1), ezért itt még nem szerkeszthető.
 */
class StatusPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var StatusPage|null $page */
        $page = $this->route('statusPage');

        return [
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('status_pages', 'slug')->ignore($page?->id)],
            'is_public' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'remove_password' => ['nullable', 'boolean'],
            'monitors' => ['nullable', 'array'],
            'monitors.*' => ['integer', Rule::exists('monitors', 'id')->where('user_id', $this->user()?->id)->whereNull('deleted_at')],
            'display_name' => ['nullable', 'array'],
            'display_name.*' => ['nullable', 'string', 'max:120'],
            'sort_order' => ['nullable', 'array'],
            'sort_order.*' => ['nullable', 'integer', 'between:0,65535'],
        ];
    }

    /**
     * A kiválasztott monitorok az id => pivot-adat alakban a sync()-hez.
     *
     * @return array<int, array{sort_order: int, display_name: string|null}>
     */
    public function monitorSync(): array
    {
        $sync = [];
        $position = 0;

        foreach (array_unique(array_map('intval', (array) $this->input('monitors', []))) as $id) {
            $name = trim((string) ($this->input("display_name.{$id}") ?? ''));
            $order = $this->input("sort_order.{$id}");

            $sync[$id] = ['sort_order' => $order === null || $order === '' ? $position : (int) $order, 'display_name' => $name === '' ? null : $name];
            $position++;
        }

        return $sync;
    }
}
