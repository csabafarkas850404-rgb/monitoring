<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * A publikus bot-oldal: a User-Agentben hivatkozott leírás arról, ki és miért küld kéréseket, honnan
 * (fix kimenő IP-k), és hogyan lehet kérni, hogy ne küldjünk. A tűzfalak beállításához a lista
 * géppel olvasható formában is elérhető (/bot/ips.txt).
 */
class BotController extends Controller
{
    public function show(): View
    {
        return view('monitoring.bot', [
            'ips' => $this->outboundIps(),
            'userAgent' => config('monitoring.user_agent'),
            'contact' => config('monitoring.contact_email') ?: config('mail.from.address'),
        ]);
    }

    public function ips(): Response
    {
        return response(implode("\n", $this->outboundIps())."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * @return list<string>
     */
    private function outboundIps(): array
    {
        return array_values(array_filter((array) config('monitoring.outbound_ips'), 'is_string'));
    }
}
