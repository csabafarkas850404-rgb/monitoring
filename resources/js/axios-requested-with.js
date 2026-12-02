// resources/js/axios-csrf-header.js
//
// Minden Laravel-oldali "ez egy AJAX-kérés" ellenőrzés (pl. a middleware
// stack elágazásai a redirect-alapú és a JSON-választ adó hibakezelés
// között) az X-Requested-With fejlécre támaszkodik - ezt a resources/js/
// bootstrap.js (app.js-en keresztül, minden oldalon betöltve) már beállítja,
// de a többi önálló Vite entry point (chat.js, matches.js, discover.js,
// support.js, payment-success.js - lásd vite.config.js "input" listája)
// saját, különálló modul-gráfban futhat, ezért mindegyik importálja ezt is,
// nem hagyatkozva rá, hogy az app.js-es beállítás biztosan ugyanarra az
// axios-példányra vonatkozik.

import axios from 'axios';

axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
