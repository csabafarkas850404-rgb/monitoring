<?php

namespace Tests\Feature\Support\ErrorReporting;

use App\Support\ErrorReporting\RouteNameTranslator;
use Tests\TestCase;

class RouteNameTranslatorTest extends TestCase
{
    public function test_a_null_route_name_returns_the_unknown_route_text(): void
    {
        $this->assertSame(trans('error-reporter.unknown_route'), RouteNameTranslator::translate(null));
    }

    /**
     * Regresszió: a route_names lapos tömb ('profile.edit' => ...), a Laravel
     * dot-notation fordítókulcs-feloldása viszont beágyazottként keresné - a
     * ponttal tagolt route nevek ezért a nyers nevükkel jelentek meg.
     */
    public function test_a_dotted_route_name_is_translated_although_the_array_is_not_nested(): void
    {
        app()->setLocale('en');

        $this->assertSame('on the profile edit page', RouteNameTranslator::translate('profile.edit'));
    }

    public function test_the_translation_follows_the_active_locale(): void
    {
        app()->setLocale('hu');
        $hu = RouteNameTranslator::translate('profile.edit');

        app()->setLocale('en');

        $this->assertNotSame($hu, RouteNameTranslator::translate('profile.edit'));
    }

    public function test_an_unmapped_route_name_falls_back_to_the_raw_name(): void
    {
        $this->assertSame('some.totally-unmapped::route.name', RouteNameTranslator::translate('some.totally-unmapped::route.name'));
    }
}
