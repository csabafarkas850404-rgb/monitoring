<?php

namespace App\Http\Requests;

use App\Models\FaqCategory;
use App\Rules\Turnstile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A hibabejelentés (App\Models\SupportTicket) tényleges beküldése - lásd
 * App\Http\Controllers\SupportReportController::store(). A `category_key`
 * hiánya/"other" értéke jelenti az "Egyéb" választást. Nem bejelentkezett
 * usernél a kategória-választék a `guest_reportable=true` kategóriákra +
 * "Egyéb"-re szűkül (lásd App\Http\Controllers\SupportReportController::
 * indexben már kliens-oldalon is szűrve, ez a szerver-oldali védelem
 * ugyanahhoz).
 */
class StoreSupportTicketRequest extends FormRequest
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
        return [
            'category_key' => [
                'nullable', 'string',
                Rule::in(FaqCategory::allowedKeysFor($this->user())),
            ],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:4000'],
            'guest_email' => [Rule::requiredIf(! $this->user()), 'nullable', 'email', 'max:255'],
            // Vendégnek captcha kell (mint a belépésnél/regisztrációnál); a bejelentkezett user
            // a fiókjával azonosított, és a mobil API-n az App Check véd.
            'cf-turnstile-response' => $this->user() ? ['nullable'] : [new Turnstile],
            // Az átirat az AI-chat (csak bejelentkezett usernek elérhető) beszélgetése: vendégnek
            // tiltott, usernek korlátos (config/support.php 'ticket'), mert a JSON oszlopba
            // különben tetszőleges méretű tartalom kerülhetne.
            'chat_transcript' => $this->user()
                ? ['nullable', 'array', 'max:'.config('support.ticket.transcript_max_messages'), $this->transcriptTotalLengthRule()]
                : ['prohibited'],
            'chat_transcript.*.role' => ['required_with:chat_transcript', 'string', Rule::in(['user', 'assistant'])],
            'chat_transcript.*.content' => ['required_with:chat_transcript', 'string', 'max:'.config('support.ticket.transcript_max_message_length')],
        ];
    }

    /**
     * Az átirat összes üzenetének együttes hossza (karakter) nem haladhatja meg a
     * config/support.php 'ticket.transcript_max_total_length' értékét.
     */
    private function transcriptTotalLengthRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $total = 0;

            foreach (is_array($value) ? $value : [] as $turn) {
                $total += is_array($turn) && is_string($turn['content'] ?? null) ? mb_strlen($turn['content']) : 0;
            }

            if ($total > (int) config('support.ticket.transcript_max_total_length')) {
                $fail(__('support.report.transcript_too_long'));
            }
        };
    }

    /**
     * A hibabejelentő form (resources/views/support/report.blade.php,
     * resources/js/support.js) sima HTML form submit-ot használ (nem AJAX-
     * JSON-t), ezért a chat_transcript egy hidden mezőben, JSON stringként
     * érkezik - itt dekódoljuk tömbbé validálás előtt.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->chat_transcript) && $this->chat_transcript !== '') {
            $decoded = json_decode($this->chat_transcript, true);

            $this->merge(['chat_transcript' => is_array($decoded) ? $decoded : null]);
        } elseif ($this->chat_transcript === '') {
            $this->merge(['chat_transcript' => null]);
        }

        // Az "Egyéb" kategória a form hidden mezőjében üres stringként
        // érkezik (lásd resources/js/support.js showTicketForm()) - a
        // Rule::in() validáció null-t vár, nem üres stringet.
        if ($this->category_key === '') {
            $this->merge(['category_key' => null]);
        }
    }
}
