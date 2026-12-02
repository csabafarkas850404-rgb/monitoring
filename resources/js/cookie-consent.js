let isInitialized = false;
let modalClassRef = null;

function resolveModalClass(explicitModalClass) {
    if (explicitModalClass) {
        return explicitModalClass;
    }

    if (modalClassRef) {
        return modalClassRef;
    }

    return window.bootstrap?.Modal || null;
}

function getCookieModalElement() {
    return document.getElementById('cookieModal');
}

function buildPayload(formData) {
    const payload = {};

    formData.forEach((value, key) => {
        const matchesArrayKey = key.match(/^([^\[]+)\[([^\]]+)\]$/);

        if (!matchesArrayKey) {
            payload[key] = value;
            return;
        }

        const mainKey = matchesArrayKey[1];
        const subKey = matchesArrayKey[2];

        if (!payload[mainKey]) {
            payload[mainKey] = {};
        }

        payload[mainKey][subKey] = value;
    });

    return payload;
}

// Hozzáadtunk egy force paramétert, hogy gombnyomásra az attribútum ellenőrzést átugorhassuk
export function showCookieConsentModal(explicitModalClass, force = false) {
    const modalElement = getCookieModalElement();
    const ModalClass = resolveModalClass(explicitModalClass);

    // Ha force=true (vagyis gombra kattintottak), akkor nem érdekli az attribútum megléte
    if (!modalElement || (!force && !modalElement.hasAttribute('data-cookie-consent-should-show')) || !ModalClass) {
        return;
    }

    const cookieModal = ModalClass.getInstance(modalElement) || new ModalClass(modalElement, {
        keyboard: false,
        backdrop: 'static',
    });

    cookieModal.show();
}

async function submitCookieConsent(form) {
    const action = form.getAttribute('action');
    const method = (form.getAttribute('method') || 'POST').toUpperCase();
    const formData = new FormData(form);
    const csrfToken = document.querySelector('meta[name="csrf-token"]');

    const response = await fetch(action, {
        method: method,
        credentials: 'same-origin',
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(csrfToken ? {'X-CSRF-TOKEN': csrfToken.getAttribute('content')} : {}),
        },
        body: JSON.stringify(buildPayload(formData)),
    });

    if (!response.ok) {
        throw new Error('Cookie consent request failed.');
    }

    // A <head>-ben már futó analitikai szkriptek (GA/GTM) Turbo-navigáción át tovább mérnének egy
    // visszavonás után (és egy új elfogadás sem indítaná el őket), ezért a választható kategóriák
    // változásakor teljes újratöltés kell (nem Turbo-visit). Változatlan választásnál nincs újratöltés.
    if (selectedOptionalGroups(form) !== form.dataset.cookieConsentSaved) {
        window.location.reload();

        return;
    }

    hideCookieConsentModal();
}

// A bejelölt, választható (nem kötelező) kategóriák kulcsai, rendezve - ugyanilyen formában tárolja a
// modal data-cookie-consent-saved attribútuma a szerver által már mentett választást.
function selectedOptionalGroups(form) {
    return Array.from(form.querySelectorAll('input[type="checkbox"]:checked:not(:disabled)'))
        .map((checkbox) => (checkbox.name.match(/^allow_cookies\[([^\]]+)\]$/) || [])[1])
        .filter(Boolean)
        .sort()
        .join(',');
}

function hideCookieConsentModal() {
    const cookieModalEl = getCookieModalElement();
    const ModalClass = resolveModalClass();

    if (!cookieModalEl || !ModalClass) {
        return;
    }

    (ModalClass.getInstance(cookieModalEl) || new ModalClass(cookieModalEl)).hide();
}

function setCookieConsentError(form, visible) {
    const errorElement = form.querySelector('[data-cookie-consent-error]');

    if (errorElement) {
        errorElement.classList.toggle('d-none', !visible);
    }
}

// A mentés egyszerre csak egyszer fut; hiba esetén a modal nyitva marad, és üzenet jelenik meg.
async function saveCookieConsent(form) {
    if (form.dataset.cookieConsentSaving === '1') {
        return;
    }

    form.dataset.cookieConsentSaving = '1';
    setCookieConsentError(form, false);

    try {
        const selected = selectedOptionalGroups(form);

        await submitCookieConsent(form);

        // Újratöltés nélküli mentésnél (nem változott a választás) az új mentett állapot ugyanez.
        form.dataset.cookieConsentSaved = selected;
    } catch (error) {
        setCookieConsentError(form, true);
    } finally {
        delete form.dataset.cookieConsentSaving;
    }
}

function onCookieConsentSubmit(event) {
    if (!event.target || !event.target.matches('#cookie-consent')) {
        return;
    }

    event.preventDefault();

    saveCookieConsent(event.target);
}

// Új függvény a kattintás esemény kezelésére
function onCookieConsentClick(event) {
    // closest(): a gomb ikonjára kattintáskor az event.target az <i>, nem a gomb.
    if (!event.target || !event.target.closest || !event.target.closest('#show-cookie-consent-modal')) {
        return;
    }

    event.preventDefault();
    // Itt a true-val jelezzük, hogy kényszerítve nyíljon meg a modal
    showCookieConsentModal(modalClassRef, true);
}

// Összes elfogadása / összes elutasítása gombok kezelése
function onCookieConsentActionClick(event) {
    const actionButton = event.target ? event.target.closest('[data-cookie-consent-action]') : null;

    if (!actionButton) {
        return;
    }

    const action = actionButton.getAttribute('data-cookie-consent-action');

    if (action !== 'accept-all' && action !== 'reject-all') {
        return;
    }

    event.preventDefault();

    const form = document.getElementById('cookie-consent');

    if (!form) {
        return;
    }

    form.querySelectorAll('input[type="checkbox"]:not(:disabled)').forEach((checkbox) => {
        checkbox.checked = action === 'accept-all';
    });

    saveCookieConsent(form);
}

export function initCookieConsent(options = {}) {
    if (typeof document === 'undefined') {
        return;
    }

    modalClassRef = resolveModalClass(options.Modal);

    if (!isInitialized) {
        document.addEventListener('submit', onCookieConsentSubmit);
        document.addEventListener('click', onCookieConsentClick); // Kattintás figyelő hozzáadása
        document.addEventListener('click', onCookieConsentActionClick); // Összes elfogadása / elutasítása
        isInitialized = true;
    }

    showCookieConsentModal(modalClassRef);
}

export default initCookieConsent;
