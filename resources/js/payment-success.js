// resources/js/payment-success.js
//
// A payment/success.blade.php oldal kliens-oldali pollingja. A Stripe
// checkout sikeres visszairányítása (success_url) és a tényleges
// feldolgozás (checkout.session.completed webhook -> StripeWebhookController,
// lásd /admin/docs/payment 1.4 pont) két KÜLÖN, aszinkron esemény - a user
// elméletileg a "pending" állapotú rekorddal landolhat itt, mielőtt a
// webhook lefutott volna. Ez a szkript a GET /payment/status végpontot
// (PaymentController::status()) kérdezi le pár másodpercenként, amíg a
// rekord state-je el nem hagyja a "pending"-et, vagy amíg el nem fogy a
// próbálkozási keret (ekkor egy "tovább tart a vártnál" üzenetre vált,
// nem hagyja örökre pörögni a spinner-t).

import axios from 'axios';
import './axios-requested-with.js';
import { onPageLoad } from './turbo-page-init.js';

const POLL_INTERVAL_MS = 2000;
const MAX_ATTEMPTS = 15; // ~30 másodperc

// Turbo Drive alatt (pl. egy fizetési előzmény sorára kattintva) nem lő
// DOMContentLoaded, ezért az onPageLoad() indítja - lásd turbo-page-init.js.
onPageLoad('payment-success-app', (root) => {
    const paymentRecordId = root.dataset.paymentRecordId;
    if (!paymentRecordId) return;

    const statusUrl = root.dataset.statusUrl;
    const i18n = {
        processing: root.dataset.i18nProcessing,
        processed: root.dataset.i18nProcessed,
        stillProcessing: root.dataset.i18nStillProcessing,
        failedTitle: root.dataset.i18nFailedTitle,
    };
    const detailsLabels = JSON.parse(root.dataset.i18nDetails || '{}');

    const messageEl = document.getElementById('payment-success-message');
    const detailsEl = document.getElementById('payment-details');
    const iconEl = document.getElementById('payment-status-icon');
    const titleEl = document.getElementById('payment-success-title');

    /**
     * Az állapot-ikon váltása (lásd resources/sass/_payment-status.scss) -
     * 'processing' | 'succeeded' | 'failed' | 'delayed'. A kirajzoló
     * animáció a CSS-ben egyszer fut le, amikor az adott SVG megjelenik.
     */
    function setState(state) {
        if (iconEl) {
            iconEl.dataset.state = state;
        }
    }

    /**
     * A tranzakció-részletek (dátum, típus, összeg, állapot, Stripe
     * azonosítók) - csak azok a mezők jelennek meg, amiknek TÉNYLEGESEN van
     * értékük (pl. subscriptionId egyszeri fizetésnél mindig null, a
     * Stripe-azonosítók pedig amíg a webhook fel nem dolgozta a checkout-ot,
     * 'pending' állapotban még nincsenek kitöltve - lásd PaymentController::
     * status() docblockja). DOM-elemenkénti építés (nem innerHTML sablon),
     * hogy egy Stripe-azonosító sosem kerülhessen be nyers HTML-ként.
     */
    function renderDetails(data) {
        if (!detailsEl) return;

        const rows = [
            [detailsLabels.date, data.dateFormatted],
            [detailsLabels.type, data.typeLabel],
            [detailsLabels.amount, data.amountFormatted],
            [detailsLabels.status, data.label],
            [detailsLabels.transactionId, data.transactionId],
            [detailsLabels.subscriptionId, data.subscriptionId],
            [detailsLabels.checkoutSessionId, data.checkoutSessionId],
            [detailsLabels.customerId, data.customerId],
        ].filter(([, value]) => value !== null && value !== undefined && value !== '');

        if (rows.length === 0) return;

        detailsEl.innerHTML = '';
        rows.forEach(([label, value]) => {
            const dt = document.createElement('dt');
            dt.className = 'col-sm-4 col-lg-3';
            dt.textContent = label;

            const dd = document.createElement('dd');
            dd.className = 'col-sm-8 col-lg-9 text-break';
            dd.textContent = value;

            detailsEl.appendChild(dt);
            detailsEl.appendChild(dd);
        });

        detailsEl.classList.remove('d-none');
    }

    function renderProcessing() {
        setState('processing');
        messageEl.textContent = i18n.processing;
    }

    function renderProcessed(status, label) {
        const succeeded = status === 'succeeded';

        setState(succeeded ? 'succeeded' : 'failed');
        messageEl.textContent = `${i18n.processed} ${label}`;

        if (!succeeded && titleEl && i18n.failedTitle) {
            titleEl.textContent = i18n.failedTitle;
        }
    }

    function renderStillProcessing() {
        setState('delayed');
        messageEl.textContent = i18n.stillProcessing;
    }

    let attempts = 0;

    async function poll() {
        attempts += 1;

        try {
            const { data } = await axios.get(statusUrl, {
                params: { payment_record_id: paymentRecordId },
            });

            if (data.status === 'pending') {
                if (attempts >= MAX_ATTEMPTS) {
                    renderStillProcessing();
                    return;
                }

                setTimeout(poll, POLL_INTERVAL_MS);
                return;
            }

            renderProcessed(data.status, data.label);
            renderDetails(data);

            // GA4 "purchase" - KIZÁRÓLAG 'succeeded'-nél (nem 'failed'/
            // 'canceled'-nél is, amikre a fenti renderProcessed() ugyanúgy
            // lefut). sessionStorage-os védelem, hogy az oldal frissítése
            // (a rekord ekkor már nem 'pending', tehát a poll() azonnal
            // 'succeeded'-et kapna vissza) ne duplázza az eventet.
            try {
                const gaKey = 'ga_purchase_tracked_' + paymentRecordId;
                if (root.dataset.trackPurchase !== '0' && data.status === 'succeeded' && !sessionStorage.getItem(gaKey)) {
                    sessionStorage.setItem(gaKey, '1');
                    window.dataLayer = window.dataLayer || [];
                    window.dataLayer.push({
                        event: 'purchase',
                        transaction_id: paymentRecordId,
                        value: data.amount,
                        currency: (data.currency || '').toUpperCase(),
                    });
                }
            } catch (e) {
                // sessionStorage blokkolva (pl. privát böngészés) - a fizetés
                // sikeres feldolgozását ez nem befolyásolhatja.
            }
        } catch (e) {
            console.error('Fizetési állapot lekérdezése sikertelen', e);

            if (attempts >= MAX_ATTEMPTS) {
                renderStillProcessing();
                return;
            }

            setTimeout(poll, POLL_INTERVAL_MS);
        }
    }

    renderProcessing();
    poll();
});
