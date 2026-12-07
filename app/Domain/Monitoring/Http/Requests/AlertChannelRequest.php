<?php

namespace App\Domain\Monitoring\Http\Requests;

use App\Domain\Monitoring\Models\AlertChannel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Új e-mail riasztási csatorna. Egy cím felhasználónként egyszer vehető fel
 * (a cím titkosítva tárolódik, ezért a duplikátumot a kicsomagolt címeken
 * ellenőrizzük, nem adatbázis-megszorítással).
 */
class AlertChannelRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'email:rfc', 'max:254'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('address')) {
                return;
            }

            $address = $this->normalizedAddress();
            $taken = AlertChannel::query()
                ->where('user_id', $this->user()->id)
                ->get()
                ->contains(fn (AlertChannel $channel): bool => strtolower((string) ($channel->config['address'] ?? '')) === $address);

            if ($taken) {
                $validator->errors()->add('address', __('monitoring.channels.address_taken'));
            }
        }];
    }

    public function normalizedAddress(): string
    {
        return strtolower(trim((string) $this->input('address')));
    }
}
