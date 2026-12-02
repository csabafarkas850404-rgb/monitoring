<?php

namespace Tests\Browser;

use App\Models\User;
use App\Services\ChatService;
use App\Services\MatchesService;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A chat oldal (resources/js/chat.js). Dusk alatt nincs booker-node (a
 * realtime-token 503-at ad), ezért ezek a tesztek a valós idejű réteg
 * nélküli működést fedik le: a sima HTTP-s küldést és a pollozásos
 * fallbacket.
 */
class ChatTest extends DuskTestCase
{
    /**
     * @return array{0: User, 1: User}
     */
    private function matchedPair(string $partnerName): array
    {
        $user = $this->createCompliantUser();
        $partner = $this->createCompliantUser(['name' => $partnerName]);
        app(MatchesService::class)->createMatch($user->id, $partner->id);

        return [$user, $partner];
    }

    private function openConversation(Browser $browser, User $user, User $partner): Browser
    {
        $browser->loginAs($user)->visit('/chat?user='.$partner->id);
        $this->acceptCookies($browser);

        return $browser->waitForTextIn('#chat-main-name', $partner->name)
            ->waitUntilMissing('#chat-composer.d-none');
    }

    public function test_a_new_match_appears_in_the_top_bar_and_opens_a_conversation(): void
    {
        [$user] = $this->matchedPair('Chat Csilla');

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/chat');
            $this->acceptCookies($browser);

            $browser->waitForTextIn('#chat-topbar', 'Chat Csilla')
                ->click('#chat-topbar .chat-avatar-btn')
                ->waitForTextIn('#chat-main-name', 'Chat Csilla')
                ->waitUntilMissing('#chat-composer.d-none');

            $this->assertSame([], $this->javascriptErrors($browser));
        });
    }

    public function test_a_sent_message_appears_in_the_conversation_and_is_saved(): void
    {
        [$user, $partner] = $this->matchedPair('Üzenő Ügnes');

        $this->browse(function (Browser $browser) use ($user, $partner) {
            $this->openConversation($browser, $user, $partner)
                ->type('#chat-input', 'Szia, mi újság?')
                ->click('#chat-send-btn')
                ->waitForTextIn('#chat-history .chat-bubble-row.is-own', 'Szia, mi újság?')
                ->waitForTextIn('#chat-sidebar', __('chat.sender_you_prefix').'Szia, mi újság?')
                ->assertInputValue('#chat-input', '');

            $this->assertSame([], $this->javascriptErrors($browser));
        });

        $messages = app(ChatService::class)->getConversation($partner->id, $user->id)['messages'];
        $this->assertSame(['Szia, mi újság?'], $messages->pluck('body')->all());
    }

    /**
     * A booker-node nélkül (leállás, vagy ha a realtime-token nem elérhető)
     * a nyitott beszélgetést a pollozásos fallback frissíti (lásd chat.js
     * FALLBACK_POLL_INTERVAL_MS, 20 mp).
     */
    public function test_an_incoming_message_appears_while_the_realtime_layer_is_unavailable(): void
    {
        [$user, $partner] = $this->matchedPair('Válaszoló Vera');

        $this->browse(function (Browser $browser) use ($user, $partner) {
            $this->openConversation($browser, $user, $partner);

            app(ChatService::class)->sendMessage($partner->id, $user->id, 'Megjött az üzenet?');

            $browser->waitForTextIn('#chat-history', 'Megjött az üzenet?', 30)
                ->assertMissing('#chat-history .chat-bubble-row.is-own');

            $this->assertSame([], $this->javascriptErrors($browser));
        });
    }
}
