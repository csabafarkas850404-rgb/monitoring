<?php

namespace App\Console\Commands;

use App\Support\Cities;
use App\Support\Countries;
use Collator;
use Illuminate\Console\Command;

/**
 * A kézi helyzet-választó városlistájának (database/data/cities.php, lásd
 * App\Support\Cities) előállítása a GeoNames "cities15000" exportjából
 * (https://download.geonames.org/export/dump/cities15000.zip, CC BY 4.0 -
 * a forrást a választó felületén feltüntetjük).
 *
 * Csak a támogatott országok (App\Support\Countries) városai kerülnek bele:
 * országonként a legalább MIN_POPULATION lakosú városok és a főváros, de
 * legalább MIN_CITIES_PER_COUNTRY város (a kis országokból is legyen mit
 * választani). A városrészek (PPLX) kimaradnak. Egy országon belül azonos nevű városoknál az USA-ban és
 * Kanadában az állam/tartomány rövidítése különbözteti meg őket, máshol a
 * legnépesebb marad meg. A forrásfájl nincs verziókezelve, csak az
 * eredmény.
 */
class LocationsBuildCityList extends Command
{
    protected $signature = 'locations:build-city-list
        {source : A GeoNames cities15000.txt elérési útja}
        {--output= : A kimeneti PHP-fájl (alapból database/data/cities.php)}';

    protected $description = 'Előállítja a kézi helyzet-választó városlistáját (database/data/cities.php) a GeoNames cities15000 exportjából.';

    private const int MIN_POPULATION = 50000;

    private const int MIN_CITIES_PER_COUNTRY = 5;

    /**
     * A GeoNames kanadai admin1 kódjai (számok) helyett a tartományok
     * szokásos rövidítése - az USA-ban az admin1 kód eleve az állam
     * rövidítése.
     */
    private const array CANADIAN_PROVINCES = [
        '01' => 'AB', '02' => 'BC', '03' => 'MB', '04' => 'NB', '05' => 'NL', '07' => 'NS',
        '08' => 'ON', '09' => 'PE', '10' => 'QC', '11' => 'SK', '12' => 'YT', '13' => 'NT', '14' => 'NU',
    ];

    public function handle(): int
    {
        $source = $this->argument('source');

        if (! is_readable($source)) {
            $this->error("A forrásfájl nem olvasható: {$source}");

            return self::FAILURE;
        }

        $supported = array_flip(Countries::codes());
        $byCountry = [];

        foreach ($this->rows($source) as $row) {
            if (isset($supported[$row['country']])) {
                $byCountry[$row['country']][] = $row;
            }
        }

        ksort($byCountry);
        $list = [];

        foreach ($byCountry as $country => $rows) {
            usort($rows, fn (array $a, array $b) => $b['population'] <=> $a['population']);

            $selected = array_values(array_filter(
                $rows,
                fn (array $row) => $row['population'] >= self::MIN_POPULATION || $row['is_capital'],
            ));

            if (count($selected) < self::MIN_CITIES_PER_COUNTRY) {
                $selected = array_slice($rows, 0, self::MIN_CITIES_PER_COUNTRY);
            }

            $list[$country] = $this->withUniqueNames($country, $selected);
        }

        $path = $this->option('output') ?: Cities::dataPath();
        file_put_contents($path, $this->render($list));

        $this->info(sprintf('%d város, %d ország -> %s', array_sum(array_map('count', $list)), count($list), $path));

        return self::SUCCESS;
    }

    /**
     * @return iterable<array{id: int, name: string, country: string, admin1: string, latitude: float, longitude: float, population: int, is_capital: bool}>
     */
    private function rows(string $source): iterable
    {
        $handle = fopen($source, 'r');

        while (($line = fgets($handle)) !== false) {
            $columns = explode("\t", rtrim($line, "\n"));

            // Városrészek (pl. a budapesti kerületek) - a választóban csak
            // zaj lennének, a város maga külön sorként szerepel.
            if ($columns[7] === 'PPLX') {
                continue;
            }

            yield [
                'id' => (int) $columns[0],
                'name' => $columns[1],
                'country' => $columns[8],
                'admin1' => $columns[10],
                'latitude' => round((float) $columns[4], 4),
                'longitude' => round((float) $columns[5], 4),
                'population' => (int) $columns[14],
                'is_capital' => $columns[7] === 'PPLC',
            ];
        }

        fclose($handle);
    }

    /**
     * @param  list<array<string, mixed>>  $rows  népesség szerint csökkenő sorrendben
     * @return list<array{0: int, 1: string, 2: float, 3: float}>
     */
    private function withUniqueNames(string $country, array $rows): array
    {
        $nameCounts = array_count_values(array_column($rows, 'name'));
        $seen = [];
        $cities = [];

        foreach ($rows as $row) {
            $name = $row['name'];

            if ($nameCounts[$name] > 1) {
                $region = match ($country) {
                    'US' => $row['admin1'],
                    'CA' => self::CANADIAN_PROVINCES[$row['admin1']] ?? null,
                    default => null,
                };

                if ($region === null) {
                    // Máshol a legnépesebb azonos nevű város marad meg.
                    if (isset($seen[$name])) {
                        continue;
                    }
                } else {
                    $name .= ", {$region}";
                }
            }

            $seen[$row['name']] = true;
            $cities[] = [$row['id'], $name, $row['latitude'], $row['longitude']];
        }

        // Ékezet-helyes ábécérend (a strcmp a "Békéscsaba"-t a "Budapest"
        // mögé tenné).
        $collator = new Collator('root');
        usort($cities, fn (array $a, array $b) => $collator->compare($a[1], $b[1]));

        return $cities;
    }

    /**
     * @param  array<string, list<array{0: int, 1: string, 2: float, 3: float}>>  $list
     */
    private function render(array $list): string
    {
        $lines = [
            '<?php',
            '',
            '// GENERÁLT FÁJL - ne szerkeszd kézzel, lásd App\Console\Commands\LocationsBuildCityList.',
            '// Forrás: GeoNames (https://www.geonames.org/), CC BY 4.0, cities15000 export, '.now()->toDateString().'.',
            '// Formátum: országkód => [[GeoNames ID, név, szélesség, hosszúság], ...], név szerint rendezve.',
            '',
            'return [',
        ];

        foreach ($list as $country => $cities) {
            $lines[] = "    '{$country}' => [";
            foreach ($cities as [$id, $name, $latitude, $longitude]) {
                $lines[] = sprintf('        [%d, %s, %s, %s],', $id, var_export($name, true), var_export($latitude, true), var_export($longitude, true));
            }
            $lines[] = '    ],';
        }

        $lines[] = '];';

        return implode("\n", $lines)."\n";
    }
}
