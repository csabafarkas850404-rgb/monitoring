<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Http\Requests\AlertChannelRequest;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Notifications\AlertChannelTestNotification;
use App\Domain\Monitoring\Notifications\AlertChannelVerificationNotification;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * A felhasználó riasztási csatornái. Egy e-mail csatorna csak megerősítés
 * után kap értesítést (a fiók saját címe azonnal megerősített), a
 * megerősítő link aláírt és a tulajdonos belépését kéri. A csatornák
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
        ]);
    }

    public function store(AlertChannelRequest $request): RedirectResponse
    {
        Gate::authorize('create', AlertChannel::class);

        $user = $request->user();
        $address = $request->normalizedAddress();

        $channel = new AlertChannel([
            'name' => $request->validated('name'),
            'type' => AlertChannelType::Email,
            'config' => ['address' => $address],
        ]);
        $channel->user()->associate($user);
        // A fiók saját címe már megerősített: nincs mit igazolni.
        $channel->is_verified = strtolower($user->email) === $address;
        $channel->save();

        if ($channel->is_verified) {
            return redirect()->route('alert-channels.index')->with('success', __('monitoring.channels.flash.created_verified'));
        }

        $this->sendVerification($channel, $user);

        return redirect()->route('alert-channels.index')->with('success', __('monitoring.channels.flash.created_pending', ['days' => self::VERIFICATION_LINK_DAYS]));
    }

    public function destroy(AlertChannel $channel): RedirectResponse
    {
        Gate::authorize('delete', $channel);

        $channel->delete();

        return redirect()->route('alert-channels.index')->with('success', __('monitoring.channels.flash.deleted'));
    }

    public function test(Request $request, AlertChannel $channel): RedirectResponse
    {
        Gate::authorize('update', $channel);

        if (! $channel->is_verified) {
            return back()->with('error', __('monitoring.channels.flash.test_unverified'));
        }

        Notification::route('mail', $channel->config['address'])
            ->notify((new AlertChannelTestNotification($channel))->locale($request->user()->preferredLocale()));

        return back()->with('success', __('monitoring.channels.flash.test_sent'));
    }

    public function resend(Request $request, AlertChannel $channel): RedirectResponse
    {
        Gate::authorize('update', $channel);

        if ($channel->is_verified) {
            return back()->with('success', __('monitoring.channels.flash.already_verified'));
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

    private function sendVerification(AlertChannel $channel, User $user): void
    {
        $url = URL::temporarySignedRoute('alert-channels.verify', now()->addDays(self::VERIFICATION_LINK_DAYS), ['channel' => $channel->id]);

        Notification::route('mail', $channel->config['address'])
            ->notify((new AlertChannelVerificationNotification($channel, $url))->locale($user->preferredLocale()));
    }
}
