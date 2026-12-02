import { beforeEach, describe, expect, it, vi } from 'vitest';
import axios from 'axios';
import { wireReportForm } from '../../resources/js/report-form.js';

vi.mock('axios', () => ({ default: { post: vi.fn() } }));

/** Az aszinkron submit-kezelő lefutásának megvárása. */
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

function setUpForm({ targetUserId = 7 } = {}) {
    document.body.innerHTML = `
        <form id="report-form">
            <select id="reason"><option value="spam">Spam</option><option value="harassment">Zaklatás</option></select>
            <textarea id="description"></textarea>
        </form>`;
    const form = document.getElementById('report-form');
    const modal = { hide: vi.fn() };
    wireReportForm({
        form,
        reasonSelect: document.getElementById('reason'),
        descriptionInput: document.getElementById('description'),
        reportUrlTemplate: '/users/__ID__/report',
        getTargetUserId: () => targetUserId,
        i18n: { reportSuccess: 'Köszönjük a bejelentést.', reportFailed: 'Nem sikerült elküldeni.' },
        modal,
    });

    return { form, modal };
}

function submit(form) {
    form.dispatchEvent(new Event('submit', { cancelable: true }));
}

describe('wireReportForm', () => {
    beforeEach(() => {
        vi.stubGlobal('alert', vi.fn());
        vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    it('reports the target user with the chosen reason and closes the modal', async () => {
        axios.post.mockResolvedValue({ data: {} });
        const { form, modal } = setUpForm();
        document.getElementById('reason').value = 'harassment';
        document.getElementById('description').value = 'Sértő üzenetek';

        submit(form);
        await flush();

        expect(axios.post).toHaveBeenCalledWith('/users/7/report', { reason: 'harassment', description: 'Sértő üzenetek' });
        expect(modal.hide).toHaveBeenCalled();
        expect(alert).toHaveBeenCalledWith('Köszönjük a bejelentést.');
        expect(document.getElementById('description').value).toBe('');
    });

    it('sends an empty description as null', async () => {
        axios.post.mockResolvedValue({ data: {} });
        const { form } = setUpForm();

        submit(form);
        await flush();

        expect(axios.post).toHaveBeenCalledWith('/users/7/report', { reason: 'spam', description: null });
    });

    it('keeps the modal open and tells the user when sending fails', async () => {
        axios.post.mockRejectedValue(new Error('500'));
        const { form, modal } = setUpForm();
        document.getElementById('description').value = 'Megtartandó szöveg';

        submit(form);
        await flush();

        expect(modal.hide).not.toHaveBeenCalled();
        expect(alert).toHaveBeenCalledWith('Nem sikerült elküldeni.');
        expect(document.getElementById('description').value).toBe('Megtartandó szöveg');
    });

    it('does nothing without a target user', async () => {
        const { form } = setUpForm({ targetUserId: null });

        submit(form);
        await flush();

        expect(axios.post).not.toHaveBeenCalled();
    });

    it('prevents the native form submission', () => {
        axios.post.mockResolvedValue({ data: {} });
        const { form } = setUpForm();
        const event = new Event('submit', { cancelable: true });

        form.dispatchEvent(event);

        expect(event.defaultPrevented).toBe(true);
    });
});
