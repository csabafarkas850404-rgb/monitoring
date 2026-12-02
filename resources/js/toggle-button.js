// resources/js/toggle-button.js
//
// Közös "kapcsoló gomb" csontváz - ugyanaz a minta ismétlődött kézzel a
// push-értesítés (resources/js/app.js initPushSettings()) és a helyzet-
// megosztás (initLocationSharingSettings()) kapcsolóinál: dataset.enable-
// label/disable-label alapján állított felirat egy boolean állapot szerint,
// kattintáskor letiltott gomb + elrejtett hibadoboz + aszinkron váltás +
// újra-engedélyezés.
//
// A TÉNYLEGES váltás-logikát (mit jelent "bekapcsolás"/"kikapcsolás",
// milyen speciális eredményeket - pl. push "denied"/"unsupported" - kell
// külön dobozzal/gomb-elrejtéssel kezelni) a hívó adja meg `onToggle`-ként,
// ezért ez a helper NEM próbálja meg egységesíteni a hívónkénti eltérő
// mellékhatásokat, csak a valóban azonos vázat.

/**
 * @param {object} options
 * @param {HTMLButtonElement|HTMLInputElement} options.button - gomb (felirat-váltás) vagy checkbox (kapcsoló)
 * @param {boolean} options.enabled - kezdőállapot
 * @param {HTMLElement|null|undefined} [options.errorBox] - ha az onToggle hibát dob, ez jelenik meg
 * @param {(currentEnabled: boolean) => Promise<boolean|void>} options.onToggle -
 *     a tényleges váltást végző aszinkron függvény. Az ÚJ enabled állapotot
 *     adja vissza, ha történt állapotváltás (ekkor a gomb felirata
 *     újrarenderelődik); `undefined`-et, ha a hívó már máshogy kezelte a
 *     kimenetet (pl. saját dobozzal jelzett "denied" eset, ahol nincs
 *     állapotváltás); dobott hiba esetén az `errorBox` jelenik meg.
 * @returns {{ render: () => void, readonly enabled: boolean }}
 */
export function initToggleButton({ button, enabled, errorBox, onToggle }) {
    // Kapcsoló (switch) módban a gomb egy checkbox: az állapotot a `checked`
    // mutatja, nincs szöveges felirat.
    const isSwitch = button instanceof HTMLInputElement && button.type === 'checkbox';

    function render() {
        if (isSwitch) {
            button.checked = enabled;
            return;
        }

        button.textContent = enabled ? button.dataset.disableLabel : button.dataset.enableLabel;
    }

    render();

    button.addEventListener('click', async () => {
        button.disabled = true;
        errorBox?.classList.add('d-none');

        try {
            const next = await onToggle(enabled);
            if (typeof next === 'boolean') {
                enabled = next;
                render();
            }
        } catch (e) {
            errorBox?.classList.remove('d-none');
        }

        // Switch módban a kattintás már átbillentette a checkboxot - a
        // tényleges állapotot (siker, hiba, "denied") visszaírjuk.
        render();
        button.disabled = false;
    });

    return {
        render,
        /** Az állapot külső felülírása (pl. a böngészőengedély változott). */
        setEnabled(value) {
            enabled = value;
            render();
        },
        get enabled() {
            return enabled;
        },
    };
}
