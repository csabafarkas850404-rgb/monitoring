// resources/js/http-errors.js
//
// Egy sikertelen axios-hívás user-facing üzenete: a szerver helyi nyelvű, a usernek szánt
// válasza (letiltott/nem matchelt partner, elfogyott keret, "túl sok kérés", űrlap-hiba),
// ennek hiányában a hívó saját, általános üzenete. Korábban a legtöbb hívó mindig az
// általános üzenetet mutatta, ezért a user nem tudta, hogy újra kell próbálnia, vagy
// hogy a művelet eleve nem lehetséges.
//
// A 404 és az 5xx válasz üzenetét SZÁNDÉKOSAN nem használjuk: azt a keretrendszer adja
// (angolul, pl. "No query results for model ..." / "Server Error"), nem a usernek szól.

const USER_FACING_STATUSES = [403, 409, 422, 429];

/**
 * @param {unknown} error az axios hibája
 * @param {string} fallback a hívó általános hibaüzenete
 * @returns {string}
 */
export function errorMessage(error, fallback) {
    const response = error?.response;

    if (!response || !USER_FACING_STATUSES.includes(response.status)) {
        return fallback;
    }

    const firstFieldError = Object.values(response.data?.errors ?? {})[0]?.[0];
    if (typeof firstFieldError === 'string' && firstFieldError !== '') {
        return firstFieldError;
    }

    const message = response.data?.message;

    return typeof message === 'string' && message !== '' ? message : fallback;
}
