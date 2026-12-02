// resources/js/payment-choose.js
//
// A payment/choose.blade.php csomagválasztója. A "Csomag kiválasztása" gombok
// rádiógombok, amik a lenti "Fizetés indítása" szekció űrlapjához tartoznak
// (form attribútum, lásd payment/partials/checkout-panel.blade.php): a
// kiválasztás önmagában nem indít fizetést. Ez a szkript csak a szekció
// állapotát vezérli - a szerver oldali ellenőrzés (PaymentController::
// checkoutPlan()) attól függetlenül mindent újra ellenőriz.
//
// - Amíg nincs (választható) csomag kiválasztva, a szekció inaktív
//   (fieldset[disabled]) és csak a tájékoztatót mutatja.
// - Kiválasztás után megjelenik a csomag neve/ára, és - ha van - a kérés
//   checkbox-a; a "Fizetés indítása" gomb csak a checkbox kipipálása után él.

import { onPageLoad } from './turbo-page-init.js';

function initPanel(panel) {
    const radios = Array.from(document.querySelectorAll(`input[type="radio"][form="${panel.id}"]`));
    const fieldset = panel.querySelector('[data-checkout-fieldset]');
    const empty = panel.querySelector('[data-checkout-empty]');
    const body = panel.querySelector('[data-checkout-body]');
    const planName = panel.querySelector('[data-checkout-plan]');
    const planPrice = panel.querySelector('[data-checkout-price]');
    const consent = panel.querySelector('[data-checkout-consent]');
    const submit = panel.querySelector('[data-checkout-submit]');

    const update = () => {
        const selected = radios.find((radio) => radio.checked && !radio.disabled);

        fieldset.disabled = !selected;
        empty.hidden = !!selected;
        body.hidden = !selected;
        panel.classList.toggle('checkout-panel--active', !!selected);

        // A kiválasztott csomag kártyája kiemelve (a CSS :has() nélkül is működjön).
        radios.forEach((radio) => radio.closest('.card')?.classList.toggle('plan-card--selected', radio === selected));

        if (selected) {
            planName.textContent = selected.dataset.planLabel ?? '';
            planPrice.textContent = selected.dataset.planPrice ? `(${selected.dataset.planPrice})` : '';
        }

        submit.disabled = !selected || (consent !== null && !consent.checked);
    };

    radios.forEach((radio) => radio.addEventListener('change', update));
    consent?.addEventListener('change', update);

    // Egy új csomag kiválasztásakor a korábbi pipa ne maradjon érvényben: a kérés a
    // konkrét választásra vonatkozik.
    radios.forEach((radio) => radio.addEventListener('change', () => {
        if (consent) {
            consent.checked = false;
            update();
        }
    }));

    update();
}

onPageLoad('payment-choose-app', (root) => {
    root.querySelectorAll('[data-checkout-panel]').forEach(initPanel);
});
