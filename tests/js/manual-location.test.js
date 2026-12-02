import { describe, expect, it } from 'vitest';
import { filterCities } from '../../resources/js/manual-location.js';

const cities = [
    { id: '1', name: 'Győr' },
    { id: '2', name: 'Szeged' },
    { id: '3', name: 'Székesfehérvár' },
];

describe('filterCities', () => {
    it('matches regardless of accents and letter case', () => {
        expect(filterCities(cities, 'gyor').map((city) => city.name)).toEqual(['Győr']);
        expect(filterCities(cities, 'SZEK').map((city) => city.name)).toEqual(['Székesfehérvár']);
    });

    it('returns every city for an empty query', () => {
        expect(filterCities(cities, '  ')).toHaveLength(3);
    });
});
