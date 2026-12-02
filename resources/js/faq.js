// resources/js/faq.js
//
// A GYIK oldal (resources/views/faq/index.blade.php) kereső mezője és
// kategória-navigációja. A keresés kliensoldali: a már renderelt
// kérdés-válasz párok szövegében keres, kis-/nagybetű- és ékezetfüggetlenül
// ("jelszo" = "jelszó"), szavanként (minden szónak szerepelnie kell). A
// találatot tartalmazó kategóriák kinyílnak, a többi elrejtődik; üres
// keresésnél minden visszaáll az eredeti, összecsukott állapotba.

import { onPageLoad } from './turbo-page-init.js';

const normalize = (text) => text
    .toLocaleLowerCase()
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '');

function setExpanded(category, expanded) {
    const collapse = category.querySelector('.accordion-collapse');
    const button = category.querySelector('.accordion-button');

    collapse.classList.toggle('show', expanded);
    button.classList.toggle('collapsed', !expanded);
    button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
}

onPageLoad('faq-app', (root) => {
    const input = root.querySelector('[data-faq-search]');
    const status = root.querySelector('[data-faq-status]');
    const noResults = root.querySelector('[data-faq-no-results]');
    const nav = root.querySelector('[data-faq-nav]');
    const categories = [...root.querySelectorAll('[data-faq-category]')].map((category) => ({
        element: category,
        items: [...category.querySelectorAll('[data-faq-item]')].map((item) => ({
            element: item,
            text: normalize(`${category.querySelector('.accordion-button').textContent} ${item.textContent}`),
        })),
    }));

    function search() {
        const terms = normalize(input.value).split(/\s+/).filter(Boolean);
        let matches = 0;

        for (const category of categories) {
            let categoryMatches = 0;

            for (const item of category.items) {
                const visible = terms.every((term) => item.text.includes(term));
                item.element.classList.toggle('d-none', !visible);
                categoryMatches += visible ? 1 : 0;
            }

            matches += categoryMatches;
            category.element.classList.toggle('d-none', terms.length > 0 && categoryMatches === 0);
            setExpanded(category.element, terms.length > 0 && categoryMatches > 0);
        }

        nav.classList.toggle('d-none', terms.length > 0);
        noResults.classList.toggle('d-none', terms.length === 0 || matches > 0);
        status.textContent = terms.length > 0 && matches > 0
            ? root.dataset.i18nResults.replace(':count', matches)
            : '';
    }

    function openCategory(key) {
        const category = categories.find((candidate) => candidate.element.dataset.faqCategory === key);
        if (!category) return;

        for (const other of categories) {
            setExpanded(other.element, other === category);
        }

        category.element.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    let debounce;
    input.addEventListener('input', () => {
        clearTimeout(debounce);
        debounce = setTimeout(search, 150);
    });

    nav.addEventListener('click', (event) => {
        const link = event.target.closest('[data-faq-jump]');
        if (!link) return;

        event.preventDefault();
        history.replaceState(null, '', link.getAttribute('href'));
        openCategory(link.dataset.faqJump);
    });

    // Közvetlen link egy kategóriára (pl. /faq#faq-login).
    if (location.hash.startsWith('#faq-')) {
        openCategory(location.hash.slice('#faq-'.length));
    }
});
