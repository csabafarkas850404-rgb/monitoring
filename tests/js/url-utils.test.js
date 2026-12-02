import { describe, expect, it } from 'vitest';
import { buildUrl } from '../../resources/js/url-utils.js';

describe('buildUrl', () => {
    it('replaces the __ID__ placeholder of a backend URL template with the id', () => {
        expect(buildUrl('/chat/__ID__/messages', 42)).toBe('/chat/42/messages');
    });

    it('leaves a template without a placeholder unchanged', () => {
        expect(buildUrl('/matches/list', 42)).toBe('/matches/list');
    });
});
