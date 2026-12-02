// resources/js/support.js
//
// A hibabejelentő oldal (resources/views/support/report.blade.php) kliens
// oldali logikája: kategória-választás -> a kategóriához tartozó GYIK-
// tételek felkínálása (a szerver már betöltötte, lásd data-categories) ->
// ha egyik sem segített (vagy nincs is releváns GYIK / a user "Egyéb"-et
// választott):
// - bejelentkezett usernél AI chatbot (POST /support/chat, App\Http\
//   Controllers\SupportChatController) - a "Inkább írok emailt" gomb csak
//   azután jelenik meg, hogy a user már elküldte a 4. kérdését is (lásd
//   MIN_QUESTIONS_BEFORE_EMAIL_OPTION), hogy minél kevesebben jussanak el
//   ténylegesen egy ticket megírásáig,
// - VENDÉGNÉL NINCS AI-chatbot (a /support/chat végpont is auth-hoz kötött,
//   lásd routes/web.php) - egyenesen az emailes ticket-form nyílik meg.
//
// A ticket-form sima form submit-tal megy (App\Http\Controllers\
// SupportReportController::store()) - a chat-transcriptet egy hidden mezőbe
// JSON stringként tesszük, a szerver oldal (StoreSupportTicketRequest)
// dekódolja validáláskor.

import axios from 'axios';
import './axios-requested-with.js';
import { onPageLoad } from './turbo-page-init.js';

const OTHER_VALUE = '__other__';

// Turbo Drive alatt (pl. egy beküldött ticket utáni átirányításnál) nem lő
// DOMContentLoaded, ezért az onPageLoad() indítja - lásd turbo-page-init.js.
onPageLoad('support-report-app', (root) => {

    const categories = JSON.parse(root.dataset.categories || '[]');
    const isGuest = root.dataset.isGuest === '1';
    // App\Http\Controllers\SupportReportController::index() - amíg nincs
    // ANTHROPIC_API_KEY beállítva (App\Services\SupportChatbotService::
    // isConfigured()), az AI-lépés MINDENÜTT úgy viselkedik, mintha a user
    // vendég lenne (lásd lentebb minden isGuest-es AI-elágazást) - korábban
    // ez a flag nem is létezett, a chat doboz mindig megjelent, és csak az
    // első üzenetküldés után derült ki (null reply), hogy nincs AI.
    const aiEnabled = root.dataset.aiEnabled === '1';
    const skipAiStep = isGuest || !aiEnabled;
    const transcriptMaxMessages = parseInt(root.dataset.transcriptMaxMessages, 10) || 40;
    const transcriptMaxLength = parseInt(root.dataset.transcriptMaxLength, 10) || 40000;
    const minQuestionsBeforeEmailOption = parseInt(root.dataset.minQuestionsBeforeEmail, 10) || 4;
    const urls = {
        chat: root.dataset.chatUrl,
    };
    const i18n = {
        categoryPlaceholder: root.dataset.i18nCategoryPlaceholder,
        otherOption: root.dataset.i18nOtherOption,
        tryChatButton: root.dataset.i18nTryChatButton,
        guestEscalateButton: root.dataset.i18nGuestEscalateButton,
        chatThinking: root.dataset.i18nChatThinking,
        chatUnavailable: root.dataset.i18nChatUnavailable,
        ticketOfferMessage: root.dataset.i18nTicketOfferMessage,
    };

    const categorySelect = document.getElementById('support-category');
    // A "kártyás" elrendezésben a show/hide mindig a kártya-wrapperen
    // történik (nem a benne lévő szövegen/formon) - lásd resources/views/
    // support/report.blade.php.
    const guestOtherNotice = document.getElementById('support-guest-other-notice-card');
    const itemsWrapper = document.getElementById('support-items-wrapper');
    const itemsList = document.getElementById('support-items-list');
    const tryChatBtn = document.getElementById('support-try-chat-btn');
    const noItems = document.getElementById('support-no-items-card');
    const chatBox = document.getElementById('support-chat');
    const chatMessages = document.getElementById('support-chat-messages');
    const chatUnavailable = document.getElementById('support-chat-unavailable');
    const chatInput = document.getElementById('support-chat-input');
    const chatSendBtn = document.getElementById('support-chat-send');
    const writeEmailBtn = document.getElementById('support-write-email-btn');
    const ticketFormCard = document.getElementById('support-ticket-form-card');
    const ticketCategoryKeyInput = document.getElementById('support-ticket-category-key');
    const ticketTranscriptInput = document.getElementById('support-ticket-transcript');
    const ticketEmailGroup = document.getElementById('support-ticket-email-group');
    const ticketMessage = document.getElementById('support-ticket-message');

    let selectedCategory = null; // null = "Egyéb"
    let chatHistory = [];
    let userMessageCount = 0;

    function hide(el) { el.classList.add('d-none'); }
    function show(el) { el.classList.remove('d-none'); }

    function populateCategories() {
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = i18n.categoryPlaceholder;
        categorySelect.appendChild(placeholder);

        for (const category of categories) {
            const option = document.createElement('option');
            option.value = category.key;
            option.textContent = category.title;
            categorySelect.appendChild(option);
        }

        const other = document.createElement('option');
        other.value = OTHER_VALUE;
        other.textContent = i18n.otherOption;
        categorySelect.appendChild(other);

        // Vendégnél (vagy ha nincs AI beállítva) ez a gomb sosem nyit
        // chatet (lásd escalate()), a felirata ezért mást ígér - csak
        // AI-val elérhető, bejelentkezett usernél kínálja fel kifejezetten
        // az AI-t, egyébként egyenesen a ticket-formot.
        tryChatBtn.textContent = skipAiStep ? i18n.guestEscalateButton : i18n.tryChatButton;
    }

    function resetFlow() {
        chatHistory = [];
        userMessageCount = 0;
        chatMessages.innerHTML = '';
        itemsList.innerHTML = '';
        hide(guestOtherNotice);
        hide(itemsWrapper);
        hide(noItems);
        hide(chatBox);
        hide(chatUnavailable);
        hide(writeEmailBtn);
        hide(ticketFormCard);
        ticketCategoryKeyInput.value = '';
        ticketTranscriptInput.value = '';
        if (ticketMessage) ticketMessage.value = '';
    }

    // A szerver korlátaihoz (config/support.php 'ticket') igazítva a legutóbbi
    // üzeneteket tartja meg: üzenetszám és összhossz szerint is a régiek esnek ki.
    function trimTranscript(history) {
        const trimmed = history.slice(-transcriptMaxMessages);
        let total = trimmed.reduce((sum, turn) => sum + String(turn.content).length, 0);
        while (trimmed.length > 1 && total > transcriptMaxLength) {
            total -= String(trimmed.shift().content).length;
        }

        return trimmed;
    }

    function showTicketForm() {
        hide(chatBox);
        hide(itemsWrapper);
        ticketCategoryKeyInput.value = selectedCategory ? selectedCategory.key : '';
        const transcript = trimTranscript(chatHistory);
        ticketTranscriptInput.value = transcript.length ? JSON.stringify(transcript) : '';

        if (ticketMessage && !ticketMessage.value) {
            const lastUserTurn = [...chatHistory].reverse().find((turn) => turn.role === 'user');
            if (lastUserTurn) ticketMessage.value = lastUserTurn.content;
        }

        if (isGuest) {
            show(ticketEmailGroup);
        } else {
            hide(ticketEmailGroup);
        }

        show(ticketFormCard);
        ticketFormCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    /**
     * A "nem segített a GYIK" lépés folytatása - bejelentkezett, AI-val
     * konfigurált usernél az AI-chatbotot nyitja meg, egyébként (vendégnél,
     * akinek nincs AI-hozzáférése - lásd routes/web.php /support/chat auth-
     * middleware-je -, VAGY ha nincs beállítva ANTHROPIC_API_KEY) egyenesen
     * a ticket-formot.
     */
    function escalate() {
        if (skipAiStep) {
            showTicketForm();
        } else {
            openChat();
        }
    }

    function renderItems(items) {
        itemsList.innerHTML = '';

        items.forEach((item, index) => {
            const wrapper = document.createElement('div');
            wrapper.className = 'accordion-item';

            const headingId = `support-item-heading-${index}`;
            const collapseId = `support-item-collapse-${index}`;

            wrapper.innerHTML = `
                <h2 class="accordion-header" id="${headingId}">
                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#${collapseId}" aria-expanded="false" aria-controls="${collapseId}">
                        ${item.question}
                    </button>
                </h2>
                <div id="${collapseId}" class="accordion-collapse collapse" aria-labelledby="${headingId}">
                    <div class="accordion-body">
                        <div>${item.answer}</div>
                    </div>
                </div>
            `;

            itemsList.appendChild(wrapper);
        });
    }

    function openChat() {
        show(chatBox);
        chatInput.focus();
    }

    function appendChatBubble(role, text) {
        const bubble = document.createElement('div');
        bubble.className = `support-chat-bubble support-chat-bubble--${role}`;
        bubble.textContent = text;

        chatMessages.appendChild(bubble);
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }

    function appendSystemNote(text) {
        const note = document.createElement('div');
        note.className = 'text-muted small fst-italic mt-1 mb-2';
        note.textContent = text;
        chatMessages.appendChild(note);
    }

    async function sendChatMessage(text) {
        appendChatBubble('user', text);
        chatInput.value = '';
        chatInput.disabled = true;
        chatSendBtn.disabled = true;
        appendSystemNote(i18n.chatThinking);
        userMessageCount += 1;

        // A user üzenetét MÁR ITT hozzáadjuk a history-hoz (nem csak sikeres
        // AI-válasz után) - ha az AI nem elérhető/hibázik, showTicketForm()
        // enélkül üres textarea-val nyitna, elveszítve, amit a user már
        // leírt (lásd ott a lastUserTurn előtöltést).
        chatHistory.push({ role: 'user', content: text });

        try {
            const { data } = await axios.post(urls.chat, {
                category_key: selectedCategory ? selectedCategory.key : null,
                message: text,
                // A szerver legfeljebb 20 korábbi üzenetet fogad (SendSupportChatMessageRequest): egy hosszabb
                // beszélgetésnél az utolsó 20 megy el, különben minden további kérdés 422-t kapna.
                history: chatHistory.slice(-21, -1),
            });

            chatMessages.lastChild.remove(); // "gondolkodik..." jegyzet eltávolítása

            if (!data.reply) {
                show(chatUnavailable);
                showTicketForm();
                return;
            }

            appendChatBubble('assistant', data.reply);
            chatHistory.push({ role: 'assistant', content: data.reply });

            // A "Inkább írok emailt" gomb csak azután jelenik meg, hogy a
            // user már feltette a (config('support.min_questions_before_
            // email_option')) darab kérdését - hogy minél kevesebben
            // jussanak el ténylegesen a ticket-írásig.
            if (userMessageCount >= minQuestionsBeforeEmailOption && writeEmailBtn.classList.contains('d-none')) {
                appendSystemNote(i18n.ticketOfferMessage);
                show(writeEmailBtn);
            }
        } catch (e) {
            console.error('Support chatbot hívás sikertelen', e);
            chatMessages.lastChild?.remove();
            show(chatUnavailable);
            showTicketForm();
        } finally {
            chatInput.disabled = false;
            chatSendBtn.disabled = false;
            chatInput.focus();
        }
    }

    categorySelect.addEventListener('change', () => {
        resetFlow();
        const value = categorySelect.value;

        if (value === '') {
            selectedCategory = null;
            return;
        }

        if (value === OTHER_VALUE) {
            selectedCategory = null;

            // A guestOtherNotice ("add meg az email címed") kifejezetten a
            // vendég-eset szövege - ha csak az AI hiányzik, de a user
            // bejelentkezve van, ez nem releváns (az email címe már ismert),
            // ezért csak isGuest-nél jelenik meg, nem skipAiStep-nél.
            if (isGuest) {
                show(guestOtherNotice);
                showTicketForm();
            } else if (!aiEnabled) {
                showTicketForm();
            } else {
                openChat();
            }
            return;
        }

        selectedCategory = categories.find((category) => category.key === value) || null;

        if (selectedCategory && selectedCategory.items.length > 0) {
            show(itemsWrapper);
            show(tryChatBtn);
            renderItems(selectedCategory.items);
        } else {
            show(noItems);
            escalate();
        }
    });

    tryChatBtn.addEventListener('click', () => escalate());
    writeEmailBtn.addEventListener('click', () => showTicketForm());

    chatSendBtn.addEventListener('click', () => {
        const text = chatInput.value.trim();
        if (text) sendChatMessage(text);
    });

    chatInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            chatSendBtn.click();
        }
    });

    populateCategories();

    // Szerver oldali validációs hiba után az oldal újratöltődik, a jegy-űrlap
    // viszont alapból rejtett - ilyenkor újra megnyitjuk, hogy a mezők alatti
    // hibaüzenetek (és a beírt értékek) láthatók legyenek.
    if (root.dataset.hasErrors === '1') {
        const oldKey = root.dataset.oldCategoryKey;
        selectedCategory = categories.find((category) => category.key === oldKey) || null;
        if (selectedCategory) categorySelect.value = selectedCategory.key;
        showTicketForm();
    }
});
