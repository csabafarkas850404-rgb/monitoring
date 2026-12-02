<?php

namespace Database\Seeders;

use App\Enums\Gender;
use App\Enums\IllustratedAvatar;
use App\Enums\LookingFor;
use App\Exceptions\MatchAlreadyExistsException;
use App\Models\Profile;
use App\Models\User;
use App\Services\ChatService;
use App\Services\MatchesService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Lokális dev-teszteléshez: pontosan 8, FIX (nem véletlenszerű) identitású
 * demo-usert hoz létre a fix dev-userhez (csaba@oninflo.hu, lásd
 * TestUserSeeder) matchelve - 7 nő, 1 férfi -, néhány üzenettel a
 * beszélgetés-előzményben.
 *
 * A Database\Seeders\DevMatchDemoSeeder-rel ELLENTÉTBEN (ami minden
 * futáskor 20 ÚJ, véletlenszerű User::factory()-usert hoz létre) ez a
 * seeder teljesen IDEMPOTENS, fix email-címek alapján (firstOrCreate) -
 * bármennyiszer újra lefuttatva UGYANAZT a 8 embert adja vissza, sosem hoz
 * létre duplikátumot. Ez teszi lehetővé, hogy egy teljes DB-visszaállítás
 * (pl. migrate:fresh) után egyetlen paranccsal
 * ("php artisan db:seed --class=StableDemoMatchesSeeder") újra meglegyen
 * mind a 8 match + a hozzájuk tartozó beszélgetés-előzmény.
 *
 * FONTOS, a usernek külön jelezve: a chat üzenetek a DynamoDB messages
 * tábláján TTL-lel expirálnak (lásd config('chat.message_ttl_seconds'),
 * alapból/env-ben 3600s = 1 óra!) - ez a seeder ÚJRA tudja tölteni az
 * üzeneteket (lásd ensureConversation() - csak akkor küld újakat, ha a
 * beszélgetés még üres), de ha a TTL-t nem növelik meg, az üzenetek A
 * SEEDER FUTTATÁSA UTÁN IS legfeljebb 1 óráig maradnak meg - ez NEM ennek a
 * seedernek a hibája, hanem a jelenlegi CHAT_MESSAGE_TTL_SECONDS config
 * érték natív viselkedése (lásd a beszélgetésben adott magyarázatot).
 */
class StableDemoMatchesSeeder extends Seeder
{
    /**
     * @var list<array{name: string, email: string, gender: Gender, avatar: IllustratedAvatar, birthdate: string, opener: string, reply: string}>
     */
    private const array PEOPLE = [
        [
            'name' => 'Nagy Petra',
            'email' => 'demo.petra@base-saas.test',
            'gender' => Gender::Female,
            'avatar' => IllustratedAvatar::Female1,
            'birthdate' => '1998-03-14',
            'opener' => 'Szia! Nagyon tetszett a profilod, mennyire szereted a hegyeket :)',
            'reply' => 'Szia! Köszi, örülök hogy írtál - te is szoktál túrázni?',
        ],
        [
            'name' => 'Kovács Zsófia',
            'email' => 'demo.zsofia@base-saas.test',
            'gender' => Gender::Female,
            'avatar' => IllustratedAvatar::Female2,
            'birthdate' => '1996-07-22',
            'opener' => 'Szia! Látom te is imádod a kávét, van egy jó kis helyed a városban?',
            'reply' => 'Szia! Van, majd megmutatom - te melyik kerületben laksz?',
        ],
        [
            'name' => 'Tóth Fanni',
            'email' => 'demo.fanni@base-saas.test',
            'gender' => Gender::Female,
            'avatar' => IllustratedAvatar::Female3,
            'birthdate' => '2000-11-02',
            'opener' => 'Szia! Az utolsó képed a strandon nagyon jópofa lett :D',
            'reply' => 'Szia! Köszönöm, épp a nyaralásunkról van, imádom a tengert.',
        ],
        [
            'name' => 'Szabó Luca',
            'email' => 'demo.luca@base-saas.test',
            'gender' => Gender::Female,
            'avatar' => IllustratedAvatar::Female4,
            'birthdate' => '1999-05-30',
            'opener' => 'Szia! Milyen zenéket hallgatsz mostanában?',
            'reply' => 'Szia! Most sokat mostanában indie-t, te?',
        ],
        [
            'name' => 'Horváth Emese',
            'email' => 'demo.emese@base-saas.test',
            'gender' => Gender::Female,
            'avatar' => IllustratedAvatar::Female5,
            'birthdate' => '1995-09-18',
            'opener' => 'Szia! Látom szereted a kutyákat, neked is van?',
            'reply' => 'Szia! Igen, egy border collie, imádnivaló bolond :)',
        ],
        [
            'name' => 'Varga Dóra',
            'email' => 'demo.dora@base-saas.test',
            'gender' => Gender::Female,
            'avatar' => IllustratedAvatar::Female1,
            'birthdate' => '1997-01-09',
            'opener' => 'Szia! Mizu, hogy telt a hétvégéd?',
            'reply' => 'Szia! Egész jól, kirándultunk egyet - a tiéd?',
        ],
        [
            'name' => 'Kiss Réka',
            'email' => 'demo.reka@base-saas.test',
            'gender' => Gender::Female,
            'avatar' => IllustratedAvatar::Female2,
            'birthdate' => '2001-04-25',
            'opener' => 'Szia! Nagyon jó a stílusod a képeiden, hol szoktál vásárolni?',
            'reply' => 'Szia, köszi szépen! Leginkább vintage boltokban turkálok.',
        ],
        [
            'name' => 'Molnár Bence',
            'email' => 'demo.bence@base-saas.test',
            'gender' => Gender::Male,
            'avatar' => IllustratedAvatar::Male1,
            'birthdate' => '1994-12-05',
            'opener' => 'Szia! Látom te is szereted a focit, melyik csapatnak szurkolsz?',
            'reply' => 'Szia! Igen, nagy szurkoló vagyok, te?',
        ],
    ];

    public function run(MatchesService $matchesService, ChatService $chatService): void
    {
        $me = User::where('email', 'csaba@oninflo.hu')->firstOrFail();

        foreach (self::PEOPLE as $person) {
            $user = User::firstOrCreate(
                ['email' => $person['email']],
                [
                    'name' => $person['name'],
                    'email_verified_at' => now(),
                    'password' => Hash::make('password'),
                ]
            );

            Profile::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'gender' => $person['gender'],
                    'looking_for' => LookingFor::Both,
                    'birthdate' => $person['birthdate'],
                    'illustrated_avatar_key' => $person['avatar'],
                ]
            );

            try {
                $matchesService->createMatch($me->id, $user->id);
            } catch (MatchAlreadyExistsException) {
                // Már matchelve vannak egy korábbi futásból - no-op.
            }

            $this->ensureConversation($chatService, $me->id, $user->id, $person);
        }
    }

    /**
     * Csak akkor küld üzenetet, ha a beszélgetés még teljesen üres - így a
     * seeder többszöri (pl. egy TTL-lejárat utáni "töltsd fel újra" célú)
     * futtatása nem halmoz fel duplikált köszönő-üzeneteket, ha időközben
     * a user már valódi üzeneteket váltott az adott demo-personával.
     */
    private function ensureConversation(ChatService $chatService, int $meId, int $otherId, array $person): void
    {
        if ($chatService->getConversation($meId, $otherId)['messages']->isNotEmpty()) {
            return;
        }

        $chatService->sendMessage($otherId, $meId, $person['opener']);
        $chatService->sendMessage($meId, $otherId, $person['reply']);
    }
}
