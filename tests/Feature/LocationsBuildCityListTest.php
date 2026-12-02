<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * A kézi helyzet-választó városlistájának generálása a GeoNames
 * exportjából - lásd App\Console\Commands\LocationsBuildCityList. Egy kis,
 * a GeoNames formátumát követő mintafájllal.
 */
class LocationsBuildCityListTest extends TestCase
{
    private string $source;

    private string $output;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = tempnam(sys_get_temp_dir(), 'geonames');
        $this->output = tempnam(sys_get_temp_dir(), 'cities').'.php';
    }

    protected function tearDown(): void
    {
        @unlink($this->source);
        @unlink($this->output);

        parent::tearDown();
    }

    public function test_it_skips_unsupported_countries_and_city_sections_and_sorts_by_name(): void
    {
        $this->writeSource([
            [3054643, 'Budapest', 47.4984, 19.0405, 'PPLC', 'HU', '05', 1741041],
            [715429, 'Szeged', 46.253, 20.1482, 'PPLA', 'HU', '06', 161137],
            [3053281, 'Érd', 47.3949, 18.9136, 'PPL', 'HU', '13', 63631],
            [3050616, 'Kisváros', 46.0, 18.0, 'PPL', 'HU', '01', 20000],
            [3055970, 'Angyalföld', 47.5477, 19.0797, 'PPLX', 'HU', '05', 300000],
            [1816670, 'Beijing', 39.9075, 116.3972, 'PPLC', 'CN', '22', 18960744],
        ]);

        $cities = $this->build();

        $this->assertSame(['HU'], array_keys($cities));
        // A városrész (PPLX) kimarad; mivel 5-nél kevesebb nagy város van,
        // a kisebb is bekerül (MIN_CITIES_PER_COUNTRY). Ékezet-helyes
        // ábécérend: az "Érd" az "E" betűnél, nem a "Z" után.
        $this->assertSame(['Budapest', 'Érd', 'Kisváros', 'Szeged'], array_column($cities['HU'], 1));
    }

    public function test_a_country_with_enough_large_cities_drops_the_small_ones(): void
    {
        $rows = [];
        foreach (range(1, 6) as $i) {
            $rows[] = [1000 + $i, "Nagyváros {$i}", 47.0, 19.0, 'PPL', 'HU', '01', 100000 + $i];
        }
        $rows[] = [2000, 'Kisváros', 46.0, 18.0, 'PPL', 'HU', '01', 20000];
        $this->writeSource($rows);

        $names = array_column($this->build()['HU'], 1);

        $this->assertCount(6, $names);
        $this->assertNotContains('Kisváros', $names);
    }

    public function test_same_named_us_cities_get_their_state_and_elsewhere_the_largest_one_stays(): void
    {
        $this->writeSource([
            [5746545, 'Portland', 45.5235, -122.6762, 'PPLA2', 'US', 'OR', 652503],
            [4975802, 'Portland', 43.6574, -70.2589, 'PPLA2', 'US', 'ME', 68408],
            [2867714, 'Frankfurt', 50.1155, 8.6842, 'PPLA3', 'DE', '05', 650000],
            [2925533, 'Frankfurt', 52.3471, 14.5506, 'PPLA3', 'DE', '11', 57000],
        ]);

        $cities = $this->build();

        $this->assertSame(['Portland, ME', 'Portland, OR'], array_column($cities['US'], 1));
        $this->assertSame([[2867714, 'Frankfurt', 50.1155, 8.6842]], $cities['DE']);
    }

    /**
     * @param  list<array{0: int, 1: string, 2: float, 3: float, 4: string, 5: string, 6: string, 7: int}>  $rows
     */
    private function writeSource(array $rows): void
    {
        $lines = array_map(fn (array $row) => implode("\t", [
            $row[0], $row[1], $row[1], '', $row[2], $row[3], 'P', $row[4], $row[5], '', $row[6], '', '', '', $row[7], '', '', 'UTC', '2026-01-01',
        ]), $rows);

        file_put_contents($this->source, implode("\n", $lines)."\n");
    }

    /**
     * @return array<string, list<array{0: int, 1: string, 2: float, 3: float}>>
     */
    private function build(): array
    {
        $this->artisan('locations:build-city-list', ['source' => $this->source, '--output' => $this->output])->assertSuccessful();

        return require $this->output;
    }
}
