// resources/js/manual-location.js
//
// A Platinum kézi helyzet-választó (resources/views/notifications/
// index.blade.php #manual-location-form) - országváltáskor betölti az ország
// városait (App\Http\Controllers\LocationController::cities()), a keresőmező
// pedig ékezet- és kisbetű-függetlenül szűri a listát. Az első ország
// városait a szerver rendereli, így JS nélkül is beküldhető az űrlap.

import axios from 'axios';

/**
 * Ékezet- és kisbetű-független összehasonlításhoz ("Gyor" megtalálja a
 * "Győr"-t).
 *
 * @param {string} value
 * @returns {string}
 */
export function normalizeCityName(value) {
    return value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
}

/**
 * @param {Array<{id: string, name: string}>} cities
 * @param {string} query
 * @returns {Array<{id: string, name: string}>}
 */
export function filterCities(cities, query) {
    const needle = normalizeCityName(query.trim());
    if (needle === '') {
        return cities;
    }
    return cities.filter((city) => normalizeCityName(city.name).includes(needle));
}

export default function initManualLocation() {
    const form = document.getElementById('manual-location-form');
    if (!form) {
        return;
    }

    const countrySelect = form.querySelector('[name="country"]');
    const filterInput = form.querySelector('[data-city-filter]');
    const citySelect = form.querySelector('[name="city_id"]');

    let cities = [...citySelect.options].map((option) => ({ id: option.value, name: option.textContent }));

    function render() {
        const selected = citySelect.value;
        citySelect.replaceChildren(...filterCities(cities, filterInput.value).map((city) => new Option(city.name, city.id)));
        citySelect.value = selected;
    }

    filterInput.addEventListener('input', render);

    countrySelect.addEventListener('change', async () => {
        try {
            const { data } = await axios.get(form.dataset.citiesUrl, { params: { country: countrySelect.value } });
            cities = data.cities.map((city) => ({ id: String(city.id), name: city.name }));
        } catch (error) {
            console.error('Nem sikerült betölteni a városokat', error);
            cities = [];
        }
        filterInput.value = '';
        render();
    });
}
