<?php

/*
 * A monitoring termék route-jainak oldalnevei (lásd route_names.php, amely ezt a fájlt
 * hozzáfűzi). Új, nevesített monitoring route-hoz ide kell egy sor mind a hat nyelven.
 */

return [
    'monitors.index' => 'sur la page Moniteurs',
    'monitors.create' => 'sur le formulaire de nouveau moniteur',
    'monitors.store' => 'lors de la création d\'un moniteur',
    'monitors.show' => 'sur la page de détail d\'un moniteur',
    'monitors.edit' => 'sur la page de modification d\'un moniteur',
    'monitors.update' => 'lors de l\'enregistrement d\'un moniteur',
    'monitors.destroy' => 'lors de la suppression d\'un moniteur',
    'monitors.pause' => 'lors de la mise en pause d\'un moniteur',
    'monitors.resume' => 'lors de la reprise d\'un moniteur',
    'alert-channels.index' => 'sur la page Canaux d\'alerte',
    'alert-channels.store' => 'lors de l\'enregistrement d\'un canal d\'alerte',
    'alert-channels.destroy' => 'lors de la suppression d\'un canal d\'alerte',
    'alert-channels.test' => 'lors du test d\'un canal d\'alerte',
    'alert-channels.resend' => 'lors du renvoi de l\'e-mail de confirmation',
    'alert-channels.verify' => 'lors de la confirmation d\'un canal d\'alerte',
    'status-pages.index' => 'sur la liste des pages de statut',
    'status-pages.create' => 'sur le formulaire de nouvelle page de statut',
    'status-pages.store' => 'lors de la création d\'une page de statut',
    'status-pages.edit' => 'sur la page de modification d\'une page de statut',
    'status-pages.update' => 'lors de l\'enregistrement d\'une page de statut',
    'status-pages.destroy' => 'lors de la suppression d\'une page de statut',
    'status-page.show' => 'sur la page de statut publique',
    'status-page.unlock' => 'lors du déverrouillage d\'une page de statut',
    'tools.show' => 'sur la page d\'un outil d\'audit gratuit',
    'tools.run' => 'lors de l\'exécution d\'un outil d\'audit gratuit',
    'groups.index' => 'dans la liste des groupes de clients',
    'groups.destroy' => 'lors de la suppression d\'un groupe de clients',
    'reports.show' => 'sur la page du rapport mensuel',
    'referrals.capture' => 'à l\'ouverture d\'un lien d\'invitation',
    'referrals.index' => 'sur la page de parrainage',
    'bot.show' => 'sur la page du bot',
    'bot.ips' => 'lors de la récupération de la liste des IP sortantes',
    'health.monitoring' => 'sur le point de contrôle de santé de la surveillance',
    'reports.pdf' => 'lors du téléchargement du PDF du rapport',
    'report-shares.store' => 'lors de la création d\'un partage de rapport',
    'report-shares.destroy' => 'lors de la révocation d\'un partage de rapport',
    'shared-reports.show' => 'à l\'ouverture d\'un rapport partagé',
    'shared-reports.pdf' => 'lors du téléchargement du PDF du rapport partagé',
    'seo.sitemap' => 'lors de la récupération du sitemap',
    'seo.robots' => 'lors de la récupération du robots.txt',
];
