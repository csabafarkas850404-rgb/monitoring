<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Domain\Monitoring\Delivery\AlertMessage;
use App\Domain\Monitoring\Delivery\ChannelDispatcher;
use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Exceptions\ChannelDeliveryException;
use App\Domain\Monitoring\Http\Requests\AlertChannelRequest;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Notifications\AlertChannelTestNotification;
use App\Domain\Monitoring\Notifications\AlertChannelVerificationNotification;
use App\Domain\Monitoring\Services\MonitorPlanLimits;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * A felhasználó riasztási csatornái. Az e-mail csatorna csak megerősítés után kap
 * értesítést (a fiók saját címe azonnal megerősített; a megerősítő link aláírt és a
 * tulajdonos belépését kéri). A Slack/Discord/webhook csatornát egy azonnali tesztüzenet
 * igazolja (ha nem érkezik meg, a csatorna nem jön létre), a Telegram-csevegést a
 * felhasználó a bothoz küldött kóddal köti össze (monitors:telegram-poll). A csatornák
 * monitorokhoz rendelése a monitor űrlapján történik.
 */
class AlertChannelController extends Controller
{
    private const int VERIFICATION_LINK_DAYS = 3;

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', AlertChannel::class);

        return view('monitoring.alert-channels.index', [
            'channels' => AlertChannel::query()->where('user_id', $request->user()->id)->withCount('monitors')->orderBy('name')->get(),
            'accountEmail' => $request->user()->email,
            'types' => AlertChannelType::selectableFor($request->user()),
            'allowedTypes' => app(MonitorPlanLimits::class)->allowedChannelTypes($request->user()),
        ]);
    }

    public function store(AlertChannelRequest $request, ChannelDispatcher $dispatcher): RedirectResponse
    {
        Gate::authorize('create', AlertChannel::class);

        $user = $request->user();
        $type = $request->channelType();

        $channel = new AlertChannel(['name' => $request->validated('name'), 'type' => $type, 'config' => $request->channelConfig()]);
        $channel->user()->associate($user);

        return match ($type) {
            AlertChannelType::Email => $this->storeEmail($channel, $user, $request->normalizedAddress()),
            AlertChannelType::Telegram => $this->storeTelegram($channel),
            default => $this->storeConnected($channel, $user, $dispatcher),
        };
    }

    public function destroy(AlertChannel $channel): RedirectResponse
    {
        Gate::authorize('delete', $channel);

        $channel->delete();

        return redirect()->route('alert-channels.index')->with('success', __('monitoring.channels.flash.deleted'));
    }

    public function test(Request $request, AlertChannel $channel, ChannelDispatcher $dispatcher): RedirectResponse
    {
        Gate::authorize('update', $channel);

        if (! $channel->is_verified) {
            return back()->with('error', __('monitoring.channels.flash.test_unverified'));
        }

        if ($channel->type === AlertChannelType::Email) {
            Notification::route('mail', $channel->config['address'])
                ->notify((new AlertChannelTestNotification($channel))->locale($request->user()->preferredLocale()));

            return back()->with('success', __('monitoring.channels.flash.test_sent'));
        }

        try {
            $dispatcher->send($channel, $this->testMessage($channel, $request->user()));
        } catch (ChannelDeliveryException $exception) {
            report($exception);

            return back()->with('error', __('monitoring.channels.flash.test_failed'));
        }

        return back()->with('success', __('monitoring.channels.flash.test_sent'));
    }

    public function resend(Request $request, AlertChannel $channel): RedirectResponse
    {
        Gate::authorize('update', $channel);

        if ($channel->is_verified) {
            return back()->with('success', __('monitoring.channels.flash.already_verified'));
        }

        if ($channel->type === AlertChannelType::Telegram) {
            $channel->forceFill(['config' => AlertChannelRequest::telegramLinkConfigFor()])->save();

            return back()->with('success', __('monitoring.channels.flash.code_regenerated'));
        }

        $this->sendVerification($channel, $request->user());

        return back()->with('success', __('monitoring.channels.flash.resent', ['days' => self::VERIFICATION_LINK_DAYS]));
    }

    public function verify(AlertChannel $channel): RedirectResponse
    {
        Gate::authorize('update', $channel);

        $channel->forceFill(['is_verified' => true])->save();

        return redirect()->route('alert-channels.index')->with('success', __('monitoring.channels.flash.verified'));
    }

    private function storeEmail(AlertChannel $channel, User $user, string $address): RedirectResponse
    {
        // A fiók saját címe már megerősített: nincs mit igazolni.
        $channel->is_verified = strtolower($user->email) === $address;
        $channel->save();

        if ($channel->is_verified) {
            return redirect()->route('alert-channels.index')->with('success', __('monitoring.channels.flash.created_verified'));
        }

        $this->sendVerification($channel, $user);

        return redirect()->route('alert-channels.index')->with('success', __('monitoring.channels.flash.created_pending', ['days' => self::VERIFICATION_LINK_DAYS]));
    }

    private function storeTelegram(AlertChannel $channel): RedirectResponse
    {
        $channel->is_verified = false;
        $channel->save();

        return redirect()->route('alert-channels.index')->with('success', __('monitoring.channels.flash.telegram_pending'));
    }

    /**
     * Slack, Discord, webhook: a csatorna csak akkor jön létre, ha az azonnali tesztüzenet megérkezett.
     */
    private function storeConnected(AlertChannel $channel, User $user, ChannelDispatcher $dispatcher): RedirectResponse
    {
        try {
            $dispatcher->send($channel, $this->testMessage($channel, $user));
        } catch (ChannelDeliveryException $exception) {
            report($exception);

            throw ValidationException::withMessages(['webhook_url' => __('monitoring.channels.delivery_failed')]);
        }

        $channel->is_verified = true;
        $channel->save();

        $redirect = redirect()->route('alert-channels.index')->with('success', __('monitoring.channels.flash.created_connected'));

        // A webhook titkos kulcsát (az aláíráshoz) csak most mutatjuk meg.
        return $channel->type === AlertChannelType::Webhook ? $redirect->with('webhook_secret', $channel->config['secret']) : $redirect;
    }

    private function testMessage(AlertChannel $channel, User $user): AlertMessage
    {
        $locale = $user->preferredLocale() ?? config('app.locale');

        return new AlertMessage(
            'test',
            __('monitoring.channels.test.subject', [], $locale),
            __('monitoring.channels.test.intro', ['channel' => $channel->name], $locale),
            route('monitors.index'),
        );
    }

    private function sendVerification(AlertChannel $channel, User $user): void
    {
        $url = URL::temporarySignedRoute('alert-channels.verify', now()->addDays(self::VERIFICATION_LINK_DAYS), ['channel' => $channel->id]);

        Notification::route('mail', $channel->config['address'])
            ->notify((new AlertChannelVerificationNotification($channel, $url))->locale($user->preferredLocale()));
    }
}
