<?php

namespace Tests\Browser;

use App\Enums\Gender;
use App\Enums\LookingFor;
use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Services\ChatService;
use App\Services\LikeQuotaService;
use App\Services\MatchesService;
use App\Services\UserLocationService;
use Illuminate\Support\Facades\Cache;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Mit tehet (és mit nem) egy user a saját munkamenetéből: idegen userekkel
 * való match, beszélgetés, olvasás és üzenetküldés közvetlen kérésekkel -
 * ahogy egy kíváncsi vagy rosszindulatú user a böngésző fejlesztői
 * eszközeivel tehetné -, valamint az üzenetek érvényesítése és megjelenítése.
 */
class AuthorizationJourneyTest extends DuskTestCase
{
    public function test_a_user_cannot_like_or_read_people_who_are_not_valid_candidates(): void
    {
        $user = $this->person('Néző Nóri', Gender::Female, LookingFor::Male);
        $incompatible = $this->person('Nem Kereső Nándi', Gender::Male, LookingFor::Male);
        $faraway = $this->person('Távoli Tamás', Gender::Male, LookingFor::Female, 48.2082, 16.3738);

        $this->browse(function (Browser $browser) use ($user, $incompatible, $faraway) {
            $browser->loginAs($user)->visit('/home');
            $this->acceptCookies($browser);

            $this->assertSame(403, $this->request($browser, 'POST', "/match/{$incompatible->id}")['status']);
            $this->assertSame(403, $this->request($browser, 'POST', "/match/{$faraway->id}")['status']);
            $this->assertSame(404, $this->request($browser, 'POST', '/match/999999')['status']);
            $this->assertSame(422, $this->request($browser, 'POST', "/match/{$user->id}")['status']);

            // Idegen (nem matchelt) userrel semmilyen beszélgetési művelet nem megy.
            $this->assertContains($this->request($browser, 'GET', "/chat/{$incompatible->id}/messages")['status'], [403, 404]);
            $this->assertContains($this->request($browser, 'POST', "/chat/{$incompatible->id}/messages", ['body' => 'Szia'])['status'], [403, 404, 422]);
            $this->assertContains($this->request($browser, 'POST', "/chat/{$incompatible->id}/read")['status'], [200, 403, 404]);
        });

        $this->assertSame([], DynamoMessage::all()->pluck('body')->all());
        $this->assertNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $incompatible->id]));
    }

    public function test_message_validation_and_rendering_in_a_conversation(): void
    {
        $user = $this->person('Író Ildi', Gender::Female, LookingFor::Male);
        $partner = $this->person('Olvasó Olivér', Gender::Male, LookingFor::Female);
        app(MatchesService::class)->createMatch($user->id, $partner->id);

        $this->browse(function (Browser $browser) use ($user, $partner) {
            $browser->loginAs($user)->visit('/chat?user='.$partner->id);
            $this->acceptCookies($browser);
            $browser->waitForTextIn('#chat-main-name', $partner->name)->waitUntilMissing('#chat-composer.d-none');

            // Üres és túl hosszú üzenet nem megy el.
            $this->assertSame(422, $this->request($browser, 'POST', "/chat/{$partner->id}/messages", ['body' => ''])['status']);
            $this->assertSame(422, $this->request($browser, 'POST', "/chat/{$partner->id}/messages", ['body' => str_repeat('a', 2001)])['status']);
            $this->assertSame(422, $this->request($browser, 'POST', "/chat/{$partner->id}/messages", ['body' => ['tömb']])['status']);

            // HTML és script a szövegben: sima szövegként jelenik meg, nem fut le.
            $hostile = '<img src=x onerror="window.xss=1"> <b>félkövér</b>';
            $browser->type('#chat-input', $hostile)
                ->click('#chat-send-btn')
                ->waitForTextIn('#chat-history .chat-bubble-row.is-own', $hostile);
            $this->assertNull($browser->script('return window.xss;')[0]);

            // Több soros, hosszú, emojis üzenet sértetlenül megy át.
            $long = "Első sor 😀\nMásodik sor ".str_repeat('x', 1500);
            $this->assertSame(201, $this->request($browser, 'POST', "/chat/{$partner->id}/messages", ['body' => $long])['status']);

            $this->assertSame([], $this->javascriptErrors($browser));
        });

        $messages = app(ChatService::class)->getConversation($user->id, $partner->id)['messages']->pluck('body')->all();
        $this->assertSame('<img src=x onerror="window.xss=1"> <b>félkövér</b>', $messages[0]);
        $this->assertSame("Első sor 😀\nMásodik sor ".str_repeat('x', 1500), $messages[1]);
    }

    public function test_unread_messages_are_counted_per_user_and_cleared_when_the_conversation_is_opened(): void
    {
        $user = $this->person('Olvasó Orsi', Gender::Female, LookingFor::Male);
        $partnerA = $this->person('Küldő Kristóf', Gender::Male, LookingFor::Female);
        $partnerB = $this->person('Küldő Károly', Gender::Male, LookingFor::Female);
        $matches = app(MatchesService::class);
        $matches->createMatch($user->id, $partnerA->id);
        $matches->createMatch($user->id, $partnerB->id);

        $chat = app(ChatService::class);
        $chat->sendMessage($partnerA->id, $user->id, 'Első');
        $chat->sendMessage($partnerA->id, $user->id, 'Második');
        $chat->sendMessage($partnerB->id, $user->id, 'Harmadik');

        $this->browse(function (Browser $browser) use ($user, $partnerA) {
            $browser->loginAs($user)->visit('/home');
            $this->acceptCookies($browser);

            // A süti-hozzájárulás mentése újratöltheti az oldalt: az újratöltés
            // közben indított fetch elveszik, ezért a számot várakozva olvassuk.
            $browser->waitUsing(10, 250, fn (): bool => $this->unreadChatCount($browser) === 3);

            $browser->visit('/chat?user='.$partnerA->id)
                ->waitForTextIn('#chat-history', 'Második');

            // Az A-val folytatott beszélgetés megnyitása csak az ő üzeneteit olvassa el.
            $browser->waitUsing(10, 250, fn (): bool => $this->unreadChatCount($browser) === 1);
        });
    }

    public function test_a_free_user_stops_matching_after_the_monthly_limit(): void
    {
        $user = $this->person('Lájkoló Lili', Gender::Female, LookingFor::Male);
        $limit = app(LikeQuotaService::class)->allowed($user);
        $this->assertIsInt($limit);

        $targets = collect(range(1, 3))->map(fn (int $i) => $this->person("Cél {$i}", Gender::Male, LookingFor::Female));

        // A keret majdnem elfogyott.
        Cache::put(
            (new \ReflectionMethod(LikeQuotaService::class, 'cacheKey'))->invoke(app(LikeQuotaService::class), $user),
            $limit - 1,
            now()->addDay(),
        );

        $this->browse(function (Browser $browser) use ($user, $targets, $limit) {
            $browser->loginAs($user)->visit('/home');
            $this->acceptCookies($browser);

            $this->assertSame(200, $this->request($browser, 'POST', "/match/{$targets[0]->id}")['status']);
            $this->assertSame(422, $this->request($browser, 'POST', "/match/{$targets[1]->id}")['status']);
            $this->assertSame(422, $this->request($browser, 'POST', "/match/{$targets[2]->id}")['status']);

            // Az oldal érthető üzenetet ad, nem hibaoldalt.
            $browser->visit('/discover')->waitFor('.discover-card');
            $browser->click('.discover-card');
            // A hibaüzenetet a felület böngészői párbeszédablakban mutatja.
            try {
                $browser->waitForDialog()
                    ->assertDialogOpened(__('matches.monthly_limit_reached', ['limit' => $limit]));
            } finally {
                try {
                    $browser->acceptDialog();
                } catch (\Throwable) {
                }
            }
        });
    }

    private function person(string $name, Gender $gender, LookingFor $lookingFor, float $lat = 47.4979, float $lng = 19.0402): User
    {
        $user = $this->createCompliantUser(['name' => $name]);
        $user->profile->update(['gender' => $gender, 'looking_for' => $lookingFor]);
        app(UserLocationService::class)->recordLocation($user, $lat, $lng);

        return $user;
    }

    private function unreadChatCount(Browser $browser): ?int
    {
        return $this->request($browser, 'GET', '/unread-counts')['json']['chat'] ?? null;
    }

    /**
     * Közvetlen (JSON) kérés a bejelentkezett munkamenetből, a böngésző
     * saját cookie-jaival és CSRF-tokenjével.
     *
     * @param  array<string, mixed>  $body
     * @return array{status: int, json: array<string, mixed>|null}
     */
    private function request(Browser $browser, string $method, string $url, array $body = []): array
    {
        return $browser->driver->executeAsyncScript(
            'var done = arguments[arguments.length - 1];'
            .'fetch('.json_encode($url).', {method: '.json_encode($method).', headers: {"Content-Type": "application/json", "Accept": "application/json", "X-Requested-With": "XMLHttpRequest", "X-CSRF-TOKEN": (document.querySelector("meta[name=csrf-token]") || {}).content},'
            .($method === 'GET' ? '' : ' body: JSON.stringify('.json_encode($body === [] ? new \stdClass : $body).'),')
            .'}).then(function (r) { return r.text().then(function (t) { var j = null; try { j = JSON.parse(t); } catch (e) {} done({status: r.status, json: j}); }); }).catch(function () { done({status: 0, json: null}); });'
        );
    }
}
