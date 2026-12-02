<?php

namespace Tests\Feature;

use App\DTOs\PhoneChallenge;
use App\Enums\PhoneCodePurpose;
use App\Services\PhoneChallengeStore;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Lásd App\Services\PhoneChallengeStore: a mobil API SMS-kódos műveleteinek
 * szerveroldali állapota (challenge_id mögötti, titkosított cache-bejegyzés).
 */
class PhoneChallengeStoreTest extends TestCase
{
    private const PHONE = '+36301234567';

    private PhoneChallengeStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        config(['login.sms.ttl_minutes' => 10]);
        $this->store = app(PhoneChallengeStore::class);
    }

    public function test_a_created_challenge_can_be_found_for_the_same_purpose(): void
    {
        $id = $this->store->create(self::PHONE, PhoneCodePurpose::Login);

        $challenge = $this->store->find($id, PhoneCodePurpose::Login);

        $this->assertInstanceOf(PhoneChallenge::class, $challenge);
        $this->assertSame(self::PHONE, $challenge->phoneNumber);
        $this->assertSame(PhoneCodePurpose::Login, $challenge->purpose);
        $this->assertNull($challenge->userId);
    }

    public function test_the_generated_ids_have_the_fixed_length_and_are_unique(): void
    {
        $first = $this->store->create(self::PHONE, PhoneCodePurpose::Login);
        $second = $this->store->create(self::PHONE, PhoneCodePurpose::Login);

        $this->assertSame(PhoneChallengeStore::ID_LENGTH, strlen($first));
        $this->assertNotSame($first, $second);
        $this->assertSame(PhoneChallengeStore::ID_LENGTH, strlen($this->store->newId()));
    }

    public function test_a_challenge_for_another_purpose_is_not_found(): void
    {
        $id = $this->store->create(self::PHONE, PhoneCodePurpose::Login);

        $this->assertNull($this->store->find($id, PhoneCodePurpose::AccountPhone));
    }

    public function test_a_user_bound_challenge_is_only_found_for_that_user(): void
    {
        $id = $this->store->create(self::PHONE, PhoneCodePurpose::AccountPhone, 42);

        $this->assertSame(42, $this->store->find($id, PhoneCodePurpose::AccountPhone, 42)?->userId);
        $this->assertNull($this->store->find($id, PhoneCodePurpose::AccountPhone, 43));
        $this->assertNull($this->store->find($id, PhoneCodePurpose::AccountPhone));
    }

    public function test_a_login_challenge_cannot_be_used_as_a_user_bound_one(): void
    {
        $id = $this->store->create(self::PHONE, PhoneCodePurpose::Login);

        $this->assertNull($this->store->find($id, PhoneCodePurpose::Login, 42));
    }

    public function test_an_unknown_challenge_id_is_not_found(): void
    {
        $this->assertNull($this->store->find('nem-letezik', PhoneCodePurpose::Login));
    }

    public function test_the_challenge_expires_after_the_configured_ttl(): void
    {
        $id = $this->store->create(self::PHONE, PhoneCodePurpose::Login);

        $this->travel(9)->minutes();
        $this->assertNotNull($this->store->find($id, PhoneCodePurpose::Login));

        $this->travel(2)->minutes();
        $this->assertNull($this->store->find($id, PhoneCodePurpose::Login));
    }

    public function test_putting_the_challenge_again_extends_its_lifetime(): void
    {
        $id = $this->store->create(self::PHONE, PhoneCodePurpose::Login);

        $this->travel(8)->minutes();
        $this->store->put($id, new PhoneChallenge(self::PHONE, PhoneCodePurpose::Login));

        $this->travel(8)->minutes();
        $this->assertNotNull($this->store->find($id, PhoneCodePurpose::Login));
    }

    public function test_a_forgotten_challenge_is_consumed_and_cannot_be_reused(): void
    {
        $id = $this->store->create(self::PHONE, PhoneCodePurpose::Login);

        $this->store->forget($id);

        $this->assertNull($this->store->find($id, PhoneCodePurpose::Login));
    }

    public function test_forgetting_an_unknown_id_is_harmless(): void
    {
        $this->store->forget('nem-letezik');

        $this->assertNull($this->store->find('nem-letezik', PhoneCodePurpose::Login));
    }

    public function test_the_cache_holds_neither_the_phone_number_nor_the_raw_id(): void
    {
        $id = $this->store->create(self::PHONE, PhoneCodePurpose::Login);

        $key = 'phone_challenge:'.hash('sha256', $id);
        $stored = Cache::get($key);

        $this->assertIsString($stored);
        $this->assertStringNotContainsString('3012', $stored);
        $this->assertNull(Cache::get('phone_challenge:'.$id));
    }

    public function test_a_tampered_cache_entry_is_treated_as_missing(): void
    {
        $id = $this->store->create(self::PHONE, PhoneCodePurpose::Login);
        Cache::put('phone_challenge:'.hash('sha256', $id), 'nem titkosított érték', 600);

        $this->assertNull($this->store->find($id, PhoneCodePurpose::Login));
    }
}
