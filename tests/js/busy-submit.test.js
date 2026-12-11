import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { initBusySubmit } from '../../resources/js/busy-submit.js';

function buildForm({ noBusy = false } = {}) {
    document.body.innerHTML = `
        <form id="f" method="post" ${noBusy ? 'data-no-busy' : ''}>
            <button type="submit" id="b">Mentés</button>
        </form>`;

    return { form: document.getElementById('f'), button: document.getElementById('b') };
}

function submit(form, button) {
    const event = new SubmitEvent('submit', { bubbles: true, cancelable: true, submitter: button });
    form.dispatchEvent(event);

    return event;
}

describe('initBusySubmit', () => {
    beforeAll(() => {
        // A figyelők a dokumentumon élnek: egyszer kötjük be (a modul sem turbo:load-onként teszi).
        initBusySubmit();
    });

    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('marks the submit button busy on a native submit', () => {
        const { form, button } = buildForm();

        submit(form, button);

        expect(button.classList.contains('is-busy')).toBe(true);
        expect(button.getAttribute('aria-busy')).toBe('true');
        expect(form.dataset.busy).toBe('1');
    });

    it('blocks a second submit of the same form', () => {
        const { form, button } = buildForm();

        submit(form, button);
        const second = submit(form, button);

        expect(second.defaultPrevented).toBe(true);
    });

    it('does not mark a form busy when another handler already cancelled the submit', () => {
        const { form, button } = buildForm();
        form.addEventListener('submit', (event) => event.preventDefault());

        submit(form, button);

        expect(button.classList.contains('is-busy')).toBe(false);
    });

    it('ignores forms with data-no-busy', () => {
        const { form, button } = buildForm({ noBusy: true });

        submit(form, button);

        expect(button.classList.contains('is-busy')).toBe(false);
    });

    it('clears the busy state when a Turbo submission ends', () => {
        const { form, button } = buildForm();
        form.dispatchEvent(new CustomEvent('turbo:submit-start', { bubbles: true, detail: { formSubmission: { submitter: button } } }));
        expect(button.classList.contains('is-busy')).toBe(true);

        form.dispatchEvent(new CustomEvent('turbo:submit-end', { bubbles: true }));

        expect(button.classList.contains('is-busy')).toBe(false);
        expect(form.dataset.busy).toBeUndefined();
    });

    describe('stuck Turbo submissions', () => {
        afterEach(() => {
            vi.useRealTimers();
        });

        it('releases the button after the safety timeout when no response arrives', () => {
            vi.useFakeTimers();
            const { form, button } = buildForm();
            form.dispatchEvent(new CustomEvent('turbo:submit-start', { bubbles: true, detail: { formSubmission: { submitter: button } } }));
            expect(button.classList.contains('is-busy')).toBe(true);

            vi.advanceTimersByTime(20000);

            expect(button.classList.contains('is-busy')).toBe(false);
            expect(form.dataset.busy).toBeUndefined();
        });

        it('releases the button immediately on a Turbo network error', () => {
            const { form, button } = buildForm();
            form.dispatchEvent(new CustomEvent('turbo:submit-start', { bubbles: true, detail: { formSubmission: { submitter: button } } }));

            form.dispatchEvent(new CustomEvent('turbo:fetch-request-error', { bubbles: true }));

            expect(button.classList.contains('is-busy')).toBe(false);
        });
    });
});
