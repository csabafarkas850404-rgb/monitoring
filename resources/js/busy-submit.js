// resources/js/busy-submit.js
//
// Beküldéskor a beküldő gomb "foglalt" állapotba kerül (pörgő jelző, nem kattintható), és ugyanaz az űrlap
// nem küldhető be kétszer. A gombot SZÁNDÉKOSAN nem tiltjuk le (disabled): egy letiltott beküldő gomb
// name/value értéke kimaradna az űrlapadatokból. Kikapcsolás űrlaponként: data-no-busy.
//
// Két eset: a Turbo Drive által kezelt űrlapok (turbo:submit-start / turbo:submit-end) és a natív beküldés
// (data-turbo="false" űrlapok: a böngésző teljes oldalbetöltést indít, itt a "submit" esemény).

const BUSY_CLASS = 'is-busy';

// Biztonsági határidő a Turbo-s beküldésekhez: ha ennyi idő alatt sem érkezik válasz (megszakadt/elakadt kérés),
// a pörgő jelző nem ragad be örökre - a gomb újra használható, és a felhasználó újra megpróbálhatja.
const TURBO_BUSY_TIMEOUT_MS = 20000;
const busyTimers = new WeakMap();

function markBusy(form, button) {
    form.dataset.busy = '1';
    button?.classList.add(BUSY_CLASS);
    button?.setAttribute('aria-busy', 'true');
}

function clearBusy(form) {
    clearTimeout(busyTimers.get(form));
    busyTimers.delete(form);
    delete form.dataset.busy;
    form.querySelectorAll(`.${BUSY_CLASS}`).forEach((button) => {
        button.classList.remove(BUSY_CLASS);
        button.removeAttribute('aria-busy');
    });
}

export function initBusySubmit() {
    // Natív beküldés: a Turbo által kezelt űrlapoknál a Turbo már preventDefault-ol (azokat a turbo:* események
    // intézik), a confirm()-on elbukó űrlapoknál is defaultPrevented a vége - mindkettőt kihagyjuk.
    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-no-busy')) {
            return;
        }

        if (form.dataset.busy === '1') {
            event.preventDefault();

            return;
        }

        if (event.defaultPrevented) {
            return;
        }

        markBusy(form, event.submitter ?? form.querySelector('[type="submit"]'));
    });

    document.addEventListener('turbo:submit-start', (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-no-busy')) {
            return;
        }

        markBusy(form, event.detail?.formSubmission?.submitter ?? form.querySelector('[type="submit"]'));
        clearTimeout(busyTimers.get(form));
        busyTimers.set(form, setTimeout(() => clearBusy(form), TURBO_BUSY_TIMEOUT_MS));
    });

    // Hálózati hiba (a kérés el sem jutott a szerverig / megszakadt): azonnal oldjuk fel a gombot.
    document.addEventListener('turbo:fetch-request-error', (event) => {
        const form = event.target;

        if (form instanceof HTMLFormElement) {
            clearBusy(form);
        }
    });

    document.addEventListener('turbo:submit-end', (event) => {
        if (event.target instanceof HTMLFormElement) {
            clearBusy(event.target);
        }
    });

    // Vissza-gombbal visszatöltött (bfcache) oldalon ne ragadjon "foglalt" állapotban semmi.
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('form[data-busy]').forEach(clearBusy);
    });
}
