<?php

/*
 * A monitoring termék route-jainak oldalnevei (lásd route_names.php, amely ezt a fájlt
 * hozzáfűzi). Új, nevesített monitoring route-hoz ide kell egy sor mind a hat nyelven.
 */

return [
    'monitors.index' => 'a monitorok listájában',
    'monitors.create' => 'az új monitor űrlapján',
    'monitors.store' => 'a monitor létrehozásakor',
    'monitors.show' => 'a monitor részletoldalán',
    'monitors.edit' => 'a monitor szerkesztőoldalán',
    'monitors.update' => 'a monitor mentésekor',
    'monitors.destroy' => 'a monitor törlésekor',
    'monitors.pause' => 'a monitor szüneteltetésekor',
    'monitors.resume' => 'a monitor folytatásakor',
    'alert-channels.index' => 'a riasztási csatornák oldalán',
    'alert-channels.store' => 'a riasztási csatorna mentésekor',
    'alert-channels.destroy' => 'a riasztási csatorna törlésekor',
    'alert-channels.test' => 'a riasztási csatorna tesztelésekor',
    'alert-channels.resend' => 'a megerősítő levél újraküldésekor',
    'alert-channels.verify' => 'a riasztási csatorna megerősítésekor',
    'status-pages.index' => 'a státuszoldalak listájában',
    'status-pages.create' => 'az új státuszoldal űrlapján',
    'status-pages.store' => 'a státuszoldal létrehozásakor',
    'status-pages.edit' => 'a státuszoldal szerkesztőoldalán',
    'status-pages.update' => 'a státuszoldal mentésekor',
    'status-pages.destroy' => 'a státuszoldal törlésekor',
    'status-page.show' => 'a publikus státuszoldalon',
    'status-page.unlock' => 'a státuszoldal feloldásakor',
    'tools.show' => 'az ingyenes audit-eszközök oldalán',
    'tools.run' => 'az ingyenes audit-eszköz futtatásakor',
    'groups.index' => 'az ügyfélcsoportok listájában',
    'groups.destroy' => 'az ügyfélcsoport törlésekor',
    'reports.show' => 'a havi riport oldalán',
    'referrals.capture' => 'a meghívó link megnyitásakor',
    'referrals.index' => 'a meghívók oldalán',
    'bot.show' => 'a bot-oldalon',
    'bot.ips' => 'a kimenő IP-k listájának lekérésekor',
    'health.monitoring' => 'a monitoring életjel-végpontján',
    'reports.pdf' => 'a riport PDF-jének letöltésekor',
    'report-shares.store' => 'a riport-megosztás létrehozásakor',
    'report-shares.destroy' => 'a riport-megosztás visszavonásakor',
    'shared-reports.show' => 'a megosztott riport megnyitásakor',
    'shared-reports.pdf' => 'a megosztott riport PDF-jének letöltésekor',
    'seo.sitemap' => 'a sitemap lekérésekor',
    'seo.robots' => 'a robots.txt lekérésekor',
];
