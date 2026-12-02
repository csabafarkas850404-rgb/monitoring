// resources/js/admin-aws-advisor.js
//
// Az /admin/aws-monitoring oldal AI tanácsadó chatje (admin/aws-monitoring/
// index.blade.php #aws-advisor). A beszélgetés csak a kliensen él (nem
// perzisztáljuk) - minden kérdésnél a teljes eddigi history megy a
// szervernek (AdminAwsMonitoringController::ask() -> AwsInfraAdvisorService),
// ugyanúgy, mint a support chatbotnál (resources/js/support.js).

import axios from 'axios';
import './axios-requested-with.js';

const MAX_HISTORY = 20;

function escapeHtml(value) {
    return value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

/**
 * Szűk, biztonságos markdown-részhalmaz az AI válaszaihoz: a szöveget
 * ELŐBB escape-eljük, csak utána alakítjuk át a **félkövér**, `kód`,
 * "- " felsorolás és "#" címsor jelöléseket - így nyers HTML sosem kerülhet
 * az oldalba.
 */
function renderMarkdown(text) {
    const inline = (line) => escapeHtml(line)
        .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
        .replace(/`([^`]+)`/g, '<code>$1</code>');

    const html = [];
    let listOpen = false;

    text.split('\n').forEach((rawLine) => {
        const line = rawLine.trim();
        const bullet = line.match(/^(?:[-*]|\d+\.)\s+(.*)$/);

        if (bullet) {
            if (!listOpen) {
                html.push('<ul>');
                listOpen = true;
            }
            html.push(`<li>${inline(bullet[1])}</li>`);
            return;
        }

        if (listOpen) {
            html.push('</ul>');
            listOpen = false;
        }

        if (line === '') {
            return;
        }

        const heading = line.match(/^#{1,6}\s+(.*)$/);
        html.push(heading ? `<p class="fw-semibold mb-1">${inline(heading[1])}</p>` : `<p class="mb-2">${inline(line)}</p>`);
    });

    if (listOpen) {
        html.push('</ul>');
    }

    return html.join('');
}

document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('aws-advisor');
    const form = root?.querySelector('[data-advisor-form]');
    if (!root || !form) return;

    const messages = root.querySelector('[data-advisor-messages]');
    const input = root.querySelector('[data-advisor-input]');
    const sendButton = root.querySelector('[data-advisor-send]');
    const clearButton = root.querySelector('[data-advisor-clear]');
    const suggestions = root.querySelector('[data-advisor-suggestions]');
    const i18n = {
        thinking: root.dataset.i18nThinking,
        unavailable: root.dataset.i18nUnavailable,
        error: root.dataset.i18nError,
    };

    let history = [];

    function appendBubble(role, text) {
        const bubble = document.createElement('div');
        bubble.className = `aws-advisor-bubble aws-advisor-bubble--${role}`;

        if (role === 'assistant') {
            bubble.innerHTML = renderMarkdown(text);
        } else {
            bubble.textContent = text;
        }

        messages.appendChild(bubble);
        messages.scrollTop = messages.scrollHeight;
    }

    function appendNote(text, className = 'text-muted') {
        const note = document.createElement('div');
        note.className = `${className} small fst-italic mb-2`;
        note.textContent = text;
        messages.appendChild(note);
        messages.scrollTop = messages.scrollHeight;

        return note;
    }

    function setBusy(busy) {
        input.disabled = busy;
        sendButton.disabled = busy;
        suggestions?.querySelectorAll('button').forEach((button) => {
            button.disabled = busy;
        });
    }

    async function ask(question) {
        appendBubble('user', question);
        input.value = '';
        setBusy(true);
        suggestions?.classList.add('d-none');
        clearButton.classList.remove('d-none');

        const thinking = appendNote(i18n.thinking);

        try {
            const { data } = await axios.post(root.dataset.askUrl, {
                message: question,
                history: history.slice(-MAX_HISTORY),
            });

            thinking.remove();

            if (!data.reply) {
                appendNote(i18n.unavailable, 'text-danger');
                return;
            }

            appendBubble('assistant', data.reply);
            history.push({ role: 'user', content: question }, { role: 'assistant', content: data.reply });
        } catch (error) {
            console.error('AWS tanácsadó hívás sikertelen', error);
            thinking.remove();
            appendNote(i18n.error, 'text-danger');
        } finally {
            setBusy(false);
            input.focus();
        }
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const question = input.value.trim();
        if (question !== '') {
            ask(question);
        }
    });

    // Enter = küldés, Shift+Enter = új sor.
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            form.requestSubmit();
        }
    });

    suggestions?.querySelectorAll('[data-advisor-suggestion]').forEach((button) => {
        button.addEventListener('click', () => ask(button.textContent.trim()));
    });

    clearButton.addEventListener('click', () => {
        history = [];
        messages.innerHTML = '';
        suggestions?.classList.remove('d-none');
        clearButton.classList.add('d-none');
        input.focus();
    });
});
