import { describe, expect, it } from 'vitest';
import { AVATAR_COLORS, avatarColor, initials, paintAvatarContent } from '../../resources/js/avatar-utils.js';

/**
 * A jsdom a CSS-színeket rgb()-re normalizálja - az elvárt értéket ugyanígy
 * állítjuk elő.
 */
function cssBackground(color) {
    const probe = document.createElement('div');
    probe.style.background = color;

    return probe.style.background;
}

describe('avatarColor', () => {
    it('picks a stable colour per user id from the palette', () => {
        expect(avatarColor(1)).toBe('#6f42c1');
        expect(avatarColor(9)).toBe('#6f42c1');
        expect(avatarColor(8)).toBe(AVATAR_COLORS[0]);
    });
});

describe('initials', () => {
    it.each([
        ['Anna', 'A'],
        ['  éva  ', 'É'],
        ['', '?'],
        ['   ', '?'],
        [null, '?'],
    ])('returns the upper-case first letter of %j', (name, expected) => {
        expect(initials(name)).toBe(expected);
    });
});

describe('paintAvatarContent', () => {
    it('shows the profile picture when there is an avatar URL', () => {
        const el = document.createElement('div');

        paintAvatarContent(el, { avatarUrl: 'https://cdn.test/a.jpg', userId: 3, name: 'Anna' }, { imgClassName: 'avatar-img' });

        const img = el.querySelector('img');
        expect(img.src).toBe('https://cdn.test/a.jpg');
        expect(img.className).toBe('avatar-img');
        expect(img.alt).toBe('');
        expect(img.loading).toBe('lazy');
        expect(img.decoding).toBe('async');
    });

    it('shows the coloured initial without an avatar URL', () => {
        const el = document.createElement('div');

        paintAvatarContent(el, { avatarUrl: null, userId: 3, name: 'anna' });

        expect(el.textContent).toBe('A');
        expect(el.style.background).toBe(cssBackground(AVATAR_COLORS[3]));
    });

    /**
     * A szerver nem ellenőrzi, hogy a kép tényleg létezik-e (pl. törölt S3
     * objektum) - egy törött kép helyett a kezdőbetű jelenik meg.
     */
    it('falls back to the initial when the picture fails to load', () => {
        const el = document.createElement('div');
        paintAvatarContent(el, { avatarUrl: 'https://cdn.test/missing.jpg', userId: 5, name: 'Béla' });

        el.querySelector('img').onerror();

        expect(el.querySelector('img')).toBeNull();
        expect(el.textContent).toBe('B');
        expect(el.style.background).toBe(cssBackground(AVATAR_COLORS[5]));
    });

    it('replaces the previous content when repainted', () => {
        const el = document.createElement('div');
        paintAvatarContent(el, { avatarUrl: null, userId: 1, name: 'Régi' });

        paintAvatarContent(el, { avatarUrl: 'https://cdn.test/new.jpg', userId: 1, name: 'Új' });

        expect(el.children).toHaveLength(1);
        expect(el.textContent).toBe('');
        expect(el.style.background).toBe('');
    });
});
