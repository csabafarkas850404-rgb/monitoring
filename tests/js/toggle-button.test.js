import { describe, expect, it, vi } from 'vitest';
import { initToggleButton } from '../../resources/js/toggle-button.js';

function makeButton() {
    const button = document.createElement('button');
    button.dataset.enableLabel = 'Bekapcsolás';
    button.dataset.disableLabel = 'Kikapcsolás';

    return button;
}

/** Az aszinkron click-kezelő lefutásának megvárása. */
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

describe('initToggleButton', () => {
    it('labels the button by the initial state', () => {
        const button = makeButton();

        initToggleButton({ button, enabled: true, onToggle: vi.fn() });

        expect(button.textContent).toBe('Kikapcsolás');
    });

    it('switches the label when the toggle reports a new state', async () => {
        const button = makeButton();
        const onToggle = vi.fn().mockResolvedValue(true);
        const toggle = initToggleButton({ button, enabled: false, onToggle });

        button.click();
        await flush();

        expect(onToggle).toHaveBeenCalledWith(false);
        expect(toggle.enabled).toBe(true);
        expect(button.textContent).toBe('Kikapcsolás');
        expect(button.disabled).toBe(false);
    });

    it('keeps the state when the toggle handled the outcome itself', async () => {
        const button = makeButton();
        const toggle = initToggleButton({ button, enabled: false, onToggle: vi.fn().mockResolvedValue(undefined) });

        button.click();
        await flush();

        expect(toggle.enabled).toBe(false);
        expect(button.textContent).toBe('Bekapcsolás');
    });

    it('disables the button while the toggle is running', () => {
        const button = makeButton();
        initToggleButton({ button, enabled: false, onToggle: () => new Promise(() => {}) });

        button.click();

        expect(button.disabled).toBe(true);
    });

    it('shows the error box and keeps the state when the toggle fails', async () => {
        const button = makeButton();
        const errorBox = document.createElement('div');
        errorBox.className = 'd-none';
        const toggle = initToggleButton({ button, enabled: false, errorBox, onToggle: vi.fn().mockRejectedValue(new Error('denied')) });

        button.click();
        await flush();

        expect(errorBox.classList.contains('d-none')).toBe(false);
        expect(toggle.enabled).toBe(false);
        expect(button.disabled).toBe(false);
    });

    it('hides a previous error on the next attempt', async () => {
        const button = makeButton();
        const errorBox = document.createElement('div');
        const onToggle = vi.fn().mockRejectedValueOnce(new Error('denied')).mockResolvedValueOnce(true);
        initToggleButton({ button, enabled: false, errorBox, onToggle });
        button.click();
        await flush();

        button.click();
        await flush();

        expect(errorBox.classList.contains('d-none')).toBe(true);
    });
});

describe('initToggleButton switch mode', () => {
    function makeSwitch() {
        const input = document.createElement('input');
        input.type = 'checkbox';

        return input;
    }

    it('mirrors the state in the checkbox', async () => {
        const input = makeSwitch();
        const toggle = initToggleButton({ button: input, enabled: true, onToggle: vi.fn().mockResolvedValue(false) });

        expect(input.checked).toBe(true);

        input.click();
        await flush();

        expect(toggle.enabled).toBe(false);
        expect(input.checked).toBe(false);
    });

    it('restores the real state when the toggle fails', async () => {
        const input = makeSwitch();
        initToggleButton({ button: input, enabled: false, errorBox: document.createElement('div'), onToggle: vi.fn().mockRejectedValue(new Error('x')) });

        input.click();
        await flush();

        expect(input.checked).toBe(false);
    });
});
