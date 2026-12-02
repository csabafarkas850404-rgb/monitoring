// resources/js/discover.js
//
// A "Felfedezés" aloldal (resources/views/discover/index.blade.php) kliens
// oldali logikája: azoknak a userekhez tartozó profiloknak a betöltése
// (GET /discover/list, lásd DiscoverController::list()), akikkel a
// bejelentkezett user MÉG nincs matchelve és nem is lájkolta, kártyás rácsban.
// Egy kártyára kattintva LÁJK megy le (POST /match/{user}, a meglévő
// MatchController::store() JSON-választ adó ága - lásd ott): a match csak
// akkor jön létre, ha a másik fél már korábban lájkolta a usert. A kártya
// mindkét esetben eltűnik a rácsból.

import axios from 'axios';
import './axios-requested-with.js';
import { paintAvatarContent } from './avatar-utils.js';
import { buildUrl } from './url-utils.js';
import { errorMessage } from './http-errors.js';
import { renderEmptyState } from './grid-empty-state.js';
import { onPageLoad } from './turbo-page-init.js';

// turbo:load (NEM DOMContentLoaded) - lásd resources/js/chat.js hasonló
// docblockja: Turbo Drive alatt (resources/js/app.js) ez az oldal
// reload nélkül, többször is "megnyílhat", a turbo:load minden ilyen
// látogatáson (és a kezdeti oldalbetöltésen is) lefut.
// Az indítást az onPageLoad() végzi (lásd resources/js/turbo-page-init.js):
// az első Turbo-navigációnál is lefut, amikor a modul a turbo:load után töltődik be.
onPageLoad('discover-app', async (root) => {

    const grid = document.getElementById('discover-grid');
    const status = document.getElementById('discover-status');
    const announce = (text) => { if (status) status.textContent = text; };
    const urls = {
        list: root.dataset.listUrl,
        filter: root.dataset.filterUrl,
        match: root.dataset.matchUrlTemplate,
    };
    const i18n = {
        empty: root.dataset.i18nEmpty,
        emptyTitle: root.dataset.i18nEmptyTitle,
        emptyAction: root.dataset.i18nEmptyAction,
        locationTitle: root.dataset.i18nLocationTitle,
        locationRequired: root.dataset.i18nLocationRequired,
        shareLocationButton: root.dataset.i18nShareLocationButton,
        locationError: root.dataset.i18nLocationError,
        locationNotSaved: root.dataset.i18nLocationNotSaved,
        profilesLoaded: root.dataset.i18nProfilesLoaded,
        matchedToastTitle: root.dataset.i18nMatchedToastTitle,
        matchedToastBody: root.dataset.i18nMatchedToastBody,
        likedToastTitle: root.dataset.i18nLikedToastTitle,
        likedToastBody: root.dataset.i18nLikedToastBody,
        matchFailed: root.dataset.i18nMatchFailed,
        loadFailedTitle: root.dataset.i18nLoadFailedTitle,
        loadFailed: root.dataset.i18nLoadFailed,
        retry: root.dataset.i18nRetry,
        filterFirstHint: root.dataset.i18nFilterFirstHint,
        filterError: root.dataset.i18nFilterError,
        summaryAge: root.dataset.i18nSummaryAge,
        summaryDistance: root.dataset.i18nSummaryDistance,
        unit: { km: root.dataset.i18nUnitKm, mi: root.dataset.i18nUnitMi },
        lookingFor: JSON.parse(root.dataset.i18nLookingFor || '{}'),
    };

    function showEmpty(message = i18n.empty) {
        // Fő művelet: a szűrő módosítása (megnyitja a szűrő panelt) - lásd setFilterOpen().
        const action = document.createElement('button');
        action.type = 'button';
        action.className = 'btn btn-outline-primary';
        action.textContent = i18n.emptyAction;
        action.addEventListener('click', () => {
            setFilterOpen(true);
            document.getElementById('discover-filter')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });

        renderEmptyState(grid, {
            className: 'discover-empty',
            message,
            icon: 'compass',
            title: i18n.emptyTitle,
            action,
        }, announce);
    }

    // A lista betöltése elbukott (hálózat, szerverhiba): ez NEM "nincs több profil" - külön állapot,
    // újrapróbálás gombbal. Korábban az üres állapotot rajzoltuk ki, ami azt sugallta, hogy
    // nincs kit felfedezni.
    function showLoadFailed() {
        const retry = document.createElement('button');
        retry.type = 'button';
        retry.className = 'btn btn-outline-primary';
        retry.textContent = i18n.retry;
        retry.addEventListener('click', () => {
            retry.disabled = true;
            loadList();
        });

        renderEmptyState(grid, {
            className: 'discover-empty',
            message: i18n.loadFailed,
            icon: 'wifi-off',
            title: i18n.loadFailedTitle,
            action: retry,
        }, announce);
    }

    // A user itt explicit kattint - a böngésző natív engedélykérése erre a
    // hívásra jogosan felugorhat (lásd resources/js/app.js
    // initLocationHeartbeat() docblockja: automatikusan, oldalbetöltéskor
    // SOHA nem kérünk engedélyt, csak egy ilyen valódi user-akcióra).
    function showLocationRequired() {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-primary';
        button.textContent = i18n.shareLocationButton;
        button.addEventListener('click', () => {
            if (typeof window.shareLocationNow !== 'function') {
                return;
            }

            button.disabled = true;
            window.shareLocationNow()
                .then(() => loadList({ afterShare: true }))
                .catch(() => {
                    alert(i18n.locationError);
                    button.disabled = false;
                });
        });

        renderEmptyState(grid, {
            className: 'discover-empty',
            message: i18n.locationRequired,
            icon: 'geo-alt',
            title: i18n.locationTitle,
            action: button,
        }, announce);
    }

    function buildCard(user) {
        const card = document.createElement('button');
        card.type = 'button';
        card.className = 'discover-card';

        const avatar = document.createElement('div');
        avatar.className = 'discover-card__avatar';

        paintAvatarContent(avatar, { avatarUrl: user.avatar_url, userId: user.id, name: user.name });
        card.appendChild(avatar);

        const name = document.createElement('div');
        name.className = 'discover-card__name';
        name.textContent = user.name;
        card.appendChild(name);

        const hint = document.createElement('div');
        hint.className = 'discover-card__hint';
        hint.innerHTML = '<i class="bi bi-heart-fill"></i>';
        card.appendChild(hint);

        card.addEventListener('click', () => matchWith(user, card));

        return card;
    }

    async function matchWith(user, card) {
        if (card.disabled) return;
        card.disabled = true;

        try {
            const { data } = await axios.post(buildUrl(urls.match, user.id));

            // GA4: a POST /match/{user} 2xx-szel tér vissza, ha a lájk rögzült
            // (lásd MatchController::store()); `matched: true`, ha a másik fél
            // már korábban lájkolta a usert, és a match ténylegesen létrejött.
            window.dataLayer = window.dataLayer || [];
            window.dataLayer.push({ event: data.matched ? 'match_created' : 'like_sent' });

            if (typeof window.showNotificationToast === 'function') {
                if (data.matched) {
                    window.showNotificationToast(
                        i18n.matchedToastTitle,
                        i18n.matchedToastBody.replace(':name', user.name)
                    );
                } else {
                    window.showNotificationToast(
                        i18n.likedToastTitle,
                        i18n.likedToastBody.replace(':name', user.name)
                    );
                }
            }

            card.remove();
            if (!grid.querySelector('.discover-card')) {
                showEmpty();
            }
        } catch (e) {
            console.error('Nem sikerült matchelni a felhasználóval', e);
            alert(errorMessage(e, i18n.matchFailed));

            // Ha a matchelés ezzel a userrel már nem lehetséges (már matchelnek, letiltás/korlátozás,
            // elköltözött a körzetből), a kártya ne maradjon ott kattintgatható zsákutcaként.
            if (e.response?.status === 409 || e.response?.status === 403) {
                card.remove();
                if (!grid.querySelector('.discover-card')) {
                    showEmpty();
                }

                return;
            }

            card.disabled = false;
        }
    }

    // afterShare: a "Helyzet megosztása" gomb sikeres küldése után hívva. Ha a
    // lista ekkor is helyzetet kér, a mentés még nem látszik az olvasó
    // adatbázisban (replikációs késés), vagy nem mentődött el: egyszer
    // újrapróbáljuk, aztán jelezzük - különben a gomb csendben ugyanazt az
    // állapotot rajzolná újra, és úgy tűnne, hogy nem csinált semmit.
    async function loadList({ afterShare = false, retried = false } = {}) {
        try {
            const { data } = await axios.get(urls.list);

            if (data.location_required) {
                if (afterShare && !retried) {
                    await new Promise((resolve) => setTimeout(resolve, 1500));
                    return loadList({ afterShare, retried: true });
                }

                showLocationRequired();

                if (afterShare) {
                    alert(i18n.locationNotSaved);
                }
                return;
            }

            if (data.users.length === 0) {
                showEmpty();
                return;
            }

            grid.innerHTML = '';
            for (const user of data.users) {
                grid.appendChild(buildCard(user));
            }
            announce(i18n.profilesLoaded.replace(':count', data.users.length));
        } catch (e) {
            console.error('Nem sikerült betölteni a felfedezhető profilokat', e);
            showLoadFailed();
        }
    }

    // ---------- szűrő (kit keresel, kor, távolság) ----------
    //
    // A mentett állapotot a szerver adja (data-filter). Amíg a user nem mentett
    // szűrőt (filter.set === false), a szűrő nyitva van, és a lista csak a
    // mentés után töltődik be.

    let filter = JSON.parse(root.dataset.filter);
    const filterForm = document.getElementById('discover-filter-form');
    const filterChips = document.getElementById('discover-filter-chips');
    const filterToggle = document.getElementById('discover-filter-toggle');
    const filterError = document.getElementById('discover-filter-error');
    const filterSave = document.getElementById('discover-filter-save');

    // A távolság km-ben tárolódik és megy a szervernek; a mező mértékegysége (km/mérföld)
    // csak megjelenítés: beküldéskor mindig km-re váltjuk vissza.
    const KM_PER_MILE = 1.609344;
    const DISTANCE_UNIT_KEY = 'discover.distanceUnit';
    let distanceUnit = 'km';

    try {
        distanceUnit = window.localStorage.getItem(DISTANCE_UNIT_KEY) === 'mi' ? 'mi' : 'km';
    } catch (e) {
        // Böngésző-tárhely nélkül marad a km.
    }

    const kmToUnit = (km) => (distanceUnit === 'mi' ? Math.round(km / KM_PER_MILE) : km);

    function renderFilterChips() {
        filterChips.replaceChildren();

        const chips = [
            ['bi-heart', i18n.lookingFor[filter.looking_for]],
            ['bi-cake2', i18n.summaryAge.replace(':min', filter.age_min).replace(':max', filter.age_max)],
            ['bi-geo-alt', i18n.summaryDistance.replace(':max', kmToUnit(filter.distance_max)).replace(':unit', i18n.unit[distanceUnit])],
        ];

        for (const [icon, text] of chips) {
            const item = document.createElement('li');
            item.className = 'discover-filter__chip';
            const iconEl = document.createElement('i');
            iconEl.className = `bi ${icon}`;
            iconEl.setAttribute('aria-hidden', 'true');
            item.append(iconEl, ` ${text}`);
            filterChips.appendChild(item);
        }
    }

    // A nyitás/zárás CSS-átmenettel történik (lásd .discover-filter--collapsed a discover.scss-ben):
    // a zárt űrlap `inert`, így nem fókuszálható és a képernyőolvasók sem érik el.
    function setFilterOpen(open) {
        if (!open && filterForm.contains(document.activeElement)) {
            filterToggle.focus();
        }

        filterForm.inert = !open;
        filterChips.hidden = !filter.set;
        filterToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        document.getElementById('discover-filter').classList.toggle('discover-filter--collapsed', !open);
    }

    function showFilterFirstHint() {
        renderEmptyState(grid, { className: 'discover-empty', message: i18n.filterFirstHint, icon: 'sliders' }, announce);
    }

    // A kor csúszkával és számmal is állítható: a két kétfogantyús csúszka (egymásra
    // rétegzett range input) és a két szám-mező kölcsönösen szinkronban van.
    const ageSlider = document.getElementById('discover-filter-age-slider');
    const ageNumbers = { min: filterForm.elements.age_min, max: filterForm.elements.age_max };
    const ageRanges = {
        min: ageSlider.querySelector('[data-age-slider="min"]'),
        max: ageSlider.querySelector('[data-age-slider="max"]'),
    };
    const ageFill = ageSlider.querySelector('.discover-filter__slider-fill');
    const ageLow = Number(ageRanges.min.min);
    const ageHigh = Number(ageRanges.min.max);

    function syncAgeSlider(source) {
        let min = Number(ageRanges.min.value);
        let max = Number(ageRanges.max.value);

        // A fogantyúk nem húzhatók egymáson túl: az éppen mozgatott áll meg.
        if (min > max) {
            if (source === 'min') {
                min = max;
            } else {
                max = min;
            }
            ageRanges.min.value = min;
            ageRanges.max.value = max;
        }

        ageNumbers.min.value = min;
        ageNumbers.max.value = max;
        ageFill.style.insetInlineStart = `${((min - ageLow) / (ageHigh - ageLow)) * 100}%`;
        ageFill.style.insetInlineEnd = `${100 - ((max - ageLow) / (ageHigh - ageLow)) * 100}%`;
    }

    function syncAgeNumber(which) {
        const value = Math.min(ageHigh, Math.max(ageLow, Math.round(Number(ageNumbers[which].value) || ageLow)));
        ageRanges[which].value = value;
        syncAgeSlider(which);
    }

    for (const which of ['min', 'max']) {
        ageRanges[which].addEventListener('input', () => syncAgeSlider(which));
        // Beírás közben ne ugráljon a mező; elhagyáskor igazítjuk a megengedett tartományhoz.
        ageNumbers[which].addEventListener('change', () => syncAgeNumber(which));
    }

    syncAgeSlider();

    // Távolság: egyetlen szám (legfeljebb ennyi km/mérföldön belül) és km/mi váltó.
    const distanceInput = filterForm.elements.distance_max;
    const distanceLabel = document.getElementById('discover-filter-distance-label');
    const distanceMaxKm = Number(distanceInput.max);
    let distanceKm = Number(distanceInput.value);

    const unitToKm = (value) => Math.min(distanceMaxKm, Math.max(1, Math.round(distanceUnit === 'mi' ? value * KM_PER_MILE : value)));

    const distanceMaxInUnit = () => (distanceUnit === 'mi' ? Math.floor(distanceMaxKm / KM_PER_MILE) : distanceMaxKm);
    const shownDistance = () => Math.min(distanceMaxInUnit(), Math.max(1, kmToUnit(distanceKm)));

    function renderDistance() {
        distanceInput.max = distanceMaxInUnit();
        distanceInput.value = shownDistance();
        distanceLabel.textContent = distanceLabel.dataset[distanceUnit === 'mi' ? 'labelMi' : 'labelKm'];
        filterForm.elements.distance_unit.value = distanceUnit;
        renderFilterChips();
    }

    distanceInput.addEventListener('change', () => {
        distanceKm = unitToKm(Number(distanceInput.value) || 1);
        renderDistance();
    });

    filterForm.querySelectorAll('input[name="distance_unit"]').forEach((radio) => radio.addEventListener('change', () => {
        distanceUnit = radio.value;

        try {
            window.localStorage.setItem(DISTANCE_UNIT_KEY, distanceUnit);
        } catch (e) {
            // Nem kritikus: csak a megjegyzett mértékegység marad el.
        }

        renderDistance();
    }));

    renderDistance();

    filterToggle.addEventListener('click', () => setFilterOpen(filterToggle.getAttribute('aria-expanded') !== 'true'));

    filterForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        filterError.classList.add('d-none');
        filterSave.disabled = true;

        // A még nem "elengedett" (change nélküli) beírt érték is számítson; a változatlan mező
        // ne váltsa át a km-et a mérföldre kerekítés miatt.
        if (Number(distanceInput.value) !== shownDistance()) {
            distanceKm = unitToKm(Number(distanceInput.value) || 1);
        }

        const data = new FormData(filterForm);

        try {
            const response = await axios.put(urls.filter, {
                looking_for: data.get('looking_for'),
                age_min: data.get('age_min'),
                age_max: data.get('age_max'),
                distance_max: distanceKm,
            });

            filter = response.data.filter;
            distanceKm = filter.distance_max;
            renderDistance();
            setFilterOpen(false);
            grid.innerHTML = '';
            await loadList();
        } catch (e) {
            const errors = e.response?.data?.errors;
            filterError.textContent = (errors && Object.values(errors)[0]?.[0]) || i18n.filterError;
            filterError.classList.remove('d-none');
        } finally {
            filterSave.disabled = false;
        }
    });

    renderFilterChips();

    if (filter.set) {
        await loadList();
    } else {
        showFilterFirstHint();
    }
});
