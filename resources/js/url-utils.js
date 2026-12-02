// A backendtől kapott URL-sablonok (pl. "/chat/__ID__") felhasználó-id-vel
// való feloldása - korábban szó szerint triplikálva élt chat.js/discover.js/
// matches.js-ben.

export function buildUrl(template, id) {
    return template.replace('__ID__', id);
}
