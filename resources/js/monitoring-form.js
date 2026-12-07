// resources/js/monitoring-form.js
//
// A monitor-űrlap (resources/views/monitoring/monitors/_form.blade.php)
// típusfüggő mezői: a kiválasztott típushoz nem tartozó mezőcsoportok
// elrejtődnek és tiltottá válnak (így nem is kerülnek elküldésre). A szerver
// a típushoz nem tartozó mezőket amúgy is eldobja (MonitorRequest), ez csak a
// kezelhetőséget segíti. JS nélkül minden mező látszik.

import { onPageLoad } from './turbo-page-init.js';

onPageLoad('monitor-form', (root) => {
    const typeSelect = root.querySelector('[data-monitor-type]');
    const groups = root.querySelectorAll('[data-for-types]');

    const apply = () => {
        const type = typeSelect.value;

        groups.forEach((group) => {
            const visible = group.dataset.forTypes.split(' ').includes(type);

            group.classList.toggle('d-none', !visible);
            group.querySelectorAll('input, select, textarea').forEach((field) => {
                field.disabled = !visible;
            });
        });
    };

    typeSelect.addEventListener('change', apply);
    apply();
});
