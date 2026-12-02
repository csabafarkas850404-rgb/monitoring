// resources/js/report-form.js
//
// A "Jelentés" modal submit-kezelője - ugyanaz a minta (axios POST a
// reportUrlTemplate + célfelhasználó ID-jára, siker/hiba alert, form reset +
// modal bezárás) a chat.js (aktív beszélgetés) és matches.js (kártyánkénti
// "3 pötty" menü) oldalán is - egyetlen helyen, innen importálva.

import axios from 'axios';
import { buildUrl } from './url-utils.js';
import { errorMessage } from './http-errors.js';

/**
 * @param {object} options
 * @param {HTMLFormElement|null} options.form
 * @param {HTMLSelectElement} options.reasonSelect
 * @param {HTMLInputElement|HTMLTextAreaElement} options.descriptionInput
 * @param {string} options.reportUrlTemplate
 * @param {() => (number|string|null)} options.getTargetUserId - a jelenleg megjelenő
 *     modal melyik userre vonatkozik (chat.js: az aktív beszélgetés partnere;
 *     matches.js: a legutóbb megnyitott kártya menüje).
 * @param {{reportSuccess: string, reportFailed: string}} options.i18n
 * @param {{hide: () => void}|null} [options.modal]
 */
export function wireReportForm({ form, reasonSelect, descriptionInput, reportUrlTemplate, getTargetUserId, i18n, modal = null }) {
    form?.addEventListener('submit', async (event) => {
        event.preventDefault();

        const targetUserId = getTargetUserId();
        if (!targetUserId) return;

        try {
            await axios.post(buildUrl(reportUrlTemplate, targetUserId), {
                reason: reasonSelect.value,
                description: descriptionInput.value || null,
            });

            form.reset();
            modal?.hide();
            alert(i18n.reportSuccess);
        } catch (e) {
            console.error('Nem sikerült elküldeni a bejelentést', e);
            alert(errorMessage(e, i18n.reportFailed));
        }
    });
}
