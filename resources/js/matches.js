// resources/js/matches.js
//
// A "Matches" aloldal (resources/views/matches/index.blade.php) kliens
// oldali logikája: a bejelentkezett user összes matchjének betöltése
// (GET /matches/list, ugyanaz az adatforrás, mint a chat.js overview()-ja),
// és kártyás rácsban való megjelenítése. Az avatarra/névre kattintva a chat
// oldalra navigál, a kiválasztott match user_id-jával (lásd chat.js ?user=
// kezelését) - ott a beszélgetés azonnal megnyílik, extra kattintás nélkül
// írható rá üzenet. A kártya jobb felső sarkában lévő menü (3 pötty) a
// meglévő UserSafetyController (letiltás/jelentés) és az új
// MatchController::unmatch() (leválasztás) végpontokat éri el - ugyanaz a
// letiltás/jelentés minta, mint a chat.js-ben, csak kártyánként (nem egy
// aktív beszélgetéshez kötve).
//
// Az oldal megnyitásakor egyúttal POST /matches/mark-seen is fut (lásd
// MatchController::markSeen()): ez teszi olvasottá az összes még olvasatlan
// "új match" harang-értesítést (hogy eltűnjenek a dropdownból - lásd
// app.js initNotificationsDropdown()), a válaszából pedig kiderül, MELYIK
// matcheket kell "Új"-nak jelölni a kártyákon.

import axios from 'axios';
import './axios-requested-with.js';
import { Modal } from 'bootstrap';
import { paintAvatarContent } from './avatar-utils.js';
import { buildUrl } from './url-utils.js';
import { errorMessage } from './http-errors.js';
import { wireReportForm } from './report-form.js';
import { renderEmptyState } from './grid-empty-state.js';
import { onPageLoad } from './turbo-page-init.js';


function formatMatchedDate(iso) {
    const d = new Date(iso);
    return d.toLocaleDateString([], { year: 'numeric', month: '2-digit', day: '2-digit' });
}

// turbo:load (NEM DOMContentLoaded) - lásd resources/js/chat.js hasonló
// docblockja: Turbo Drive alatt (resources/js/app.js) ez az oldal reload
// nélkül, többször is "megnyílhat", a turbo:load minden ilyen látogatáson
// (és a kezdeti oldalbetöltésen is) lefut.
// Az indítást az onPageLoad() végzi (lásd resources/js/turbo-page-init.js):
// az első Turbo-navigációnál is lefut, amikor a modul a turbo:load után töltődik be.
onPageLoad('matches-app', async (root) => {

    const grid = document.getElementById('matches-grid');
    const status = document.getElementById('matches-status');
    const announce = (text) => { if (status) status.textContent = text; };
    const urls = {
        list: root.dataset.listUrl,
        markSeen: root.dataset.markSeenUrl,
        chat: root.dataset.chatUrlTemplate,
        unmatch: root.dataset.unmatchUrlTemplate,
        block: root.dataset.blockUrlTemplate,
        report: root.dataset.reportUrlTemplate,
    };
    const i18n = {
        empty: root.dataset.i18nEmpty,
        emptyTitle: root.dataset.i18nEmptyTitle,
        emptyAction: root.dataset.i18nEmptyAction,
        profilesLoaded: root.dataset.i18nProfilesLoaded,
        loadFailedTitle: root.dataset.i18nLoadFailedTitle,
        loadFailed: root.dataset.i18nLoadFailed,
        retry: root.dataset.i18nRetry,
        newBadge: root.dataset.i18nNewBadge,
        menuToggle: root.dataset.i18nMenuToggle,
        menuUnmatch: root.dataset.i18nMenuUnmatch,
        menuBlock: root.dataset.i18nMenuBlock,
        menuReport: root.dataset.i18nMenuReport,
        unmatchConfirm: root.dataset.i18nUnmatchConfirm,
        unmatchFailed: root.dataset.i18nUnmatchFailed,
        blockConfirm: root.dataset.i18nBlockConfirm,
        blockFailed: root.dataset.i18nBlockFailed,
        reportSuccess: root.dataset.i18nReportSuccess,
        reportFailed: root.dataset.i18nReportFailed,
    };

    // ---------- megerősítő modal (leválasztás / letiltás, minden kártyához közös) ----------

    const confirmModalEl = document.getElementById('matches-confirm-modal');
    const confirmTitleEl = document.getElementById('matches-confirm-title');
    const confirmBodyEl = document.getElementById('matches-confirm-body');
    const confirmSubmitBtn = document.getElementById('matches-confirm-submit-btn');
    const confirmModal = confirmModalEl ? new Modal(confirmModalEl) : null;
    let pendingConfirmAction = null;

    function openConfirmModal({ title, body, buttonLabel, onConfirm }) {
        confirmTitleEl.textContent = title;
        confirmBodyEl.textContent = body;
        confirmSubmitBtn.textContent = buttonLabel;
        pendingConfirmAction = onConfirm;
        confirmModal?.show();
    }

    confirmSubmitBtn?.addEventListener('click', () => {
        if (!pendingConfirmAction) return;
        const action = pendingConfirmAction;
        pendingConfirmAction = null;
        confirmModal?.hide();
        action();
    });

    // ---------- jelentés (megosztott modal minden kártyához) ----------

    const reportModalEl = document.getElementById('matches-report-modal');
    const reportForm = document.getElementById('matches-report-form');
    const reportReasonSelect = document.getElementById('matches-report-reason');
    const reportDescriptionInput = document.getElementById('matches-report-description');
    const reportModal = reportModalEl ? new Modal(reportModalEl) : null;
    let reportTargetUserId = null;

    wireReportForm({
        form: reportForm,
        reasonSelect: reportReasonSelect,
        descriptionInput: reportDescriptionInput,
        reportUrlTemplate: urls.report,
        getTargetUserId: () => reportTargetUserId,
        i18n,
        modal: reportModal,
    });

    // ---------- kártya felépítése ----------

    function buildCard(match, isNew) {
        const card = document.createElement('div');
        card.className = `match-card${isNew ? ' match-card--new' : ''}`;
        card.dataset.userId = match.user_id;

        if (isNew) {
            const badge = document.createElement('span');
            badge.className = 'match-card__badge';
            badge.textContent = i18n.newBadge;
            card.appendChild(badge);
        }

        const menu = document.createElement('div');
        menu.className = 'dropdown match-card__menu';
        menu.innerHTML = `
            <button type="button" class="match-card__menu-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="${i18n.menuToggle}">
                <i class="bi bi-three-dots-vertical"></i>
            </button>
            <div class="dropdown-menu dropdown-menu-end">
                <button type="button" class="dropdown-item" data-action="unmatch">${i18n.menuUnmatch}</button>
                <button type="button" class="dropdown-item" data-action="block">${i18n.menuBlock}</button>
                <button type="button" class="dropdown-item text-danger" data-action="report">${i18n.menuReport}</button>
            </div>
        `;
        menu.querySelector('[data-action="unmatch"]').addEventListener('click', () => unmatchUser(match, card));
        menu.querySelector('[data-action="block"]').addEventListener('click', () => blockUser(match, card));
        menu.querySelector('[data-action="report"]').addEventListener('click', () => {
            reportTargetUserId = match.user_id;
            reportModal?.show();
        });
        card.appendChild(menu);

        const avatarLink = document.createElement('a');
        avatarLink.className = 'match-card__avatar';
        avatarLink.href = buildUrl(urls.chat, match.user_id);

        paintAvatarContent(avatarLink, { avatarUrl: match.avatar_url, userId: match.user_id, name: match.name });
        card.appendChild(avatarLink);

        const nameLink = document.createElement('a');
        nameLink.className = 'match-card__name';
        nameLink.href = buildUrl(urls.chat, match.user_id);
        nameLink.textContent = match.name;
        card.appendChild(nameLink);

        const meta = document.createElement('div');
        meta.className = 'match-card__meta';
        meta.textContent = formatMatchedDate(match.matched_at);
        card.appendChild(meta);

        return card;
    }

    function removeCard(card) {
        card.remove();
        if (!grid.querySelector('.match-card')) {
            showEmpty();
        }
    }

    // Leválasztás és letiltás ugyanazt a mintát követi: POST a megfelelő
    // végpontra, siker esetén eltűnik a kártya, hiba esetén console.error
    // (fejlesztői log, a kivétellel) + a hívó által megadott felhasználó-
    // facing üzenet (alert).
    async function postAndRemoveCard(url, card, logMessage, failMessage) {
        try {
            await axios.post(url);
            removeCard(card);
        } catch (e) {
            console.error(logMessage, e);
            alert(errorMessage(e, failMessage));
        }
    }

    function unmatchUser(match, card) {
        openConfirmModal({
            title: i18n.menuUnmatch,
            body: i18n.unmatchConfirm.replace(':name', match.name),
            buttonLabel: i18n.menuUnmatch,
            onConfirm: () => postAndRemoveCard(
                buildUrl(urls.unmatch, match.user_id), card,
                'Nem sikerült leválasztani a felhasználót', i18n.unmatchFailed,
            ),
        });
    }

    function blockUser(match, card) {
        openConfirmModal({
            title: i18n.menuBlock,
            body: i18n.blockConfirm.replace(':name', match.name),
            buttonLabel: i18n.menuBlock,
            onConfirm: () => postAndRemoveCard(
                buildUrl(urls.block, match.user_id), card,
                'Nem sikerült letiltani a felhasználót', i18n.blockFailed,
            ),
        });
    }

    // ---------- betöltés ----------

    function showEmpty() {
        // Fő művelet: a Felfedezés (innen lehet új matchet szerezni).
        const action = document.createElement('a');
        action.className = 'btn btn-primary';
        action.href = root.dataset.discoverUrl;
        action.textContent = i18n.emptyAction;

        renderEmptyState(grid, {
            className: 'matches-empty',
            message: i18n.empty,
            icon: 'heart',
            title: i18n.emptyTitle,
            action,
        }, announce);
    }

    // A lista betöltése elbukott (hálózat, szerverhiba): ez NEM "még nincs matched" - egy
    // üres állapot azt sugallná, hogy a user elvesztette a matcheit. Külön állapot, újrapróbálással.
    function showLoadFailed() {
        const retry = document.createElement('button');
        retry.type = 'button';
        retry.className = 'btn btn-outline-primary';
        retry.textContent = i18n.retry;
        retry.addEventListener('click', () => {
            retry.disabled = true;
            loadMatches();
        });

        renderEmptyState(grid, {
            className: 'matches-empty',
            message: i18n.loadFailed,
            icon: 'wifi-off',
            title: i18n.loadFailedTitle,
            action: retry,
        }, announce);
    }

    let newMatchUserIds = new Set();
    try {
        const { data } = await axios.post(urls.markSeen);
        newMatchUserIds = new Set(data.new_match_user_ids);
        if (typeof window.syncUnreadNotificationsBadge === 'function') {
            window.syncUnreadNotificationsBadge(data.unread_count);
        }
    } catch (e) {
        console.error('Nem sikerült frissíteni az új match értesítéseket', e);
    }

    async function loadMatches() {
        try {
            const { data } = await axios.get(urls.list);
            const matches = [...data.matches].sort(
                (a, b) => new Date(b.matched_at).getTime() - new Date(a.matched_at).getTime()
            );

            if (matches.length === 0) {
                showEmpty();
                return;
            }

            grid.innerHTML = '';
            for (const match of matches) {
                grid.appendChild(buildCard(match, newMatchUserIds.has(match.user_id)));
            }
            if (i18n.profilesLoaded) {
                announce(i18n.profilesLoaded.replace(':count', matches.length));
            }
        } catch (e) {
            console.error('Nem sikerült betölteni a matcheket', e);
            showLoadFailed();
        }
    }

    await loadMatches();
});
