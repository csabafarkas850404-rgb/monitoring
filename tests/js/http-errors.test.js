import { describe, expect, it } from 'vitest';
import { errorMessage } from '../../resources/js/http-errors.js';

const failure = (status, data) => ({ response: { status, data } });

describe('errorMessage', () => {
    it('returns the fallback when there is no response (network error)', () => {
        expect(errorMessage(new Error('Network Error'), 'fallback')).toBe('fallback');
        expect(errorMessage(undefined, 'fallback')).toBe('fallback');
    });

    it('uses the localized server message for user-facing statuses', () => {
        expect(errorMessage(failure(403, { message: 'Nem matchelsz vele.' }), 'fallback')).toBe('Nem matchelsz vele.');
        expect(errorMessage(failure(409, { message: 'Már matchelsz.' }), 'fallback')).toBe('Már matchelsz.');
        expect(errorMessage(failure(429, { message: 'Túl sok kérés.' }), 'fallback')).toBe('Túl sok kérés.');
    });

    it('prefers the first validation error on 422', () => {
        const error = failure(422, { message: 'The given data was invalid.', errors: { body: ['Túl hosszú.', 'Másik'] } });

        expect(errorMessage(error, 'fallback')).toBe('Túl hosszú.');
    });

    it('falls back to the 422 message when there are no field errors', () => {
        expect(errorMessage(failure(422, { message: 'Elfogyott a havi keret.' }), 'fallback')).toBe('Elfogyott a havi keret.');
    });

    it('never shows framework messages of 404 and 5xx responses', () => {
        expect(errorMessage(failure(404, { message: 'No query results for model [App\\Models\\User].' }), 'fallback')).toBe('fallback');
        expect(errorMessage(failure(500, { message: 'Server Error' }), 'fallback')).toBe('fallback');
    });

    it('falls back on an empty or non-string message', () => {
        expect(errorMessage(failure(403, { message: '' }), 'fallback')).toBe('fallback');
        expect(errorMessage(failure(403, {}), 'fallback')).toBe('fallback');
        expect(errorMessage(failure(403, { message: { a: 1 } }), 'fallback')).toBe('fallback');
    });
});
