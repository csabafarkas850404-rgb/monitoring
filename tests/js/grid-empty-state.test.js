import { describe, expect, it, vi } from 'vitest';
import { renderEmptyState } from '../../resources/js/grid-empty-state.js';

describe('renderEmptyState', () => {
    it('replaces the grid content with the message and announces it', () => {
        const grid = document.createElement('div');
        grid.innerHTML = '<div class="discover-card">Régi kártya</div>';
        const announce = vi.fn();

        renderEmptyState(grid, { className: 'discover-empty text-muted', message: 'Nincs a közelben senki.' }, announce);

        expect(grid.querySelector('.discover-card')).toBeNull();
        expect(grid.querySelector('.discover-empty.text-muted').textContent).toBe('Nincs a közelben senki.');
        expect(announce).toHaveBeenCalledWith('Nincs a közelben senki.');
    });

    it('works without an announcer', () => {
        const grid = document.createElement('div');

        renderEmptyState(grid, { className: 'matches-empty', message: 'Még nincs matched.' });

        expect(grid.textContent).toBe('Még nincs matched.');
    });

    it('renders the icon, the title and the action of the empty state block', () => {
        const grid = document.createElement('div');
        const action = document.createElement('button');
        action.textContent = 'Szűrő módosítása';
        const announce = vi.fn();

        renderEmptyState(grid, { className: 'discover-empty', message: 'Nincs a közelben senki.', icon: 'compass', title: 'Nincs találat', action }, announce);

        expect(grid.querySelector('.empty-state.discover-empty')).not.toBeNull();
        expect(grid.querySelector('.empty-state__icon .bi-compass')).not.toBeNull();
        expect(grid.querySelector('.empty-state__title').textContent).toBe('Nincs találat');
        expect(grid.querySelector('.empty-state__text').textContent).toBe('Nincs a közelben senki.');
        expect(grid.querySelector('.empty-state__actions button')).toBe(action);
        // A képernyőolvasónak a cím és a szöveg együtt kerül bejelentésre.
        expect(announce).toHaveBeenCalledWith('Nincs találat. Nincs a közelben senki.');
    });
});
