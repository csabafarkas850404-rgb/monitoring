<?php

return [
    'title' => 'Notifications',
    'nav_label' => 'Notifications',
    'bell_label' => 'Notifications',
    'settings_intro' => 'Ici, tu gères les notifications affichées sous la cloche et les notifications push du navigateur. Elles concernent les événements de tes moniteurs (panne, retour à la normale, expiration proche du SSL ou du domaine) et les messages de l\'exploitant. Les e-mails liés au compte (facturation, sécurité) arrivent par e-mail, pas ici.',
    'aside_what_title' => 'Que sont ces notifications ?',
    'aside_what_text' => 'Tu les vois sous la cloche : événements de tes moniteurs (panne, retour à la normale, expiration du SSL ou du domaine) et messages de l\'exploitant.',
    'aside_alerts_title' => 'Les alertes de moniteurs se règlent ailleurs',
    'push_unavailable' => 'Ton navigateur ne prend pas en charge les notifications push, il n\'y a donc rien à régler ici. Tu vois toujours tes notifications sous la cloche ci-dessus.',
    'alert_channels_note' => 'Les autres destinataires et canaux des alertes de moniteurs (adresses e-mail supplémentaires, Slack, Discord, webhooks) ne se règlent pas ici, mais dans les canaux d\'alerte.',
    'alert_channels_link' => 'Ouvrir les canaux d\'alerte',
    'empty_recent' => 'Vous n\'avez aucune nouvelle notification.',
    'mark_all_read' => 'Tout marquer comme lu',

    'push_title' => 'Notifications push',
    'push_intro' => 'Les événements de tes moniteurs (panne, retour à la normale, expiration proche du SSL ou du domaine) et les messages de l\'exploitant arrivent aussi en notification push sur cet appareil, même quand le site n\'est pas ouvert.',
    'unread_count_failed' => 'Une erreur inattendue s\'est produite lors de la récupération du nombre de notifications non lues.',
    'push_not_configured' => 'Les notifications push nécessitent que les clés VITE_FIREBASE_* soient configurées, ce qui n\'est actuellement pas le cas.',
    'push_denied' => 'Vous avez bloqué les notifications pour ce site dans votre navigateur - pour les activer, réinitialisez l\'autorisation dans les paramètres du site de votre navigateur.',
    'push_browser_hint' => 'Après la désactivation, nous n’envoyons plus de notifications push à cet appareil, mais l’autorisation du navigateur reste active : vous pouvez la retirer complètement via l’icône du cadenas à côté de la barre d’adresse.',
    'push_unsupported' => 'Les notifications push nécessitent une connexion sécurisée (HTTPS) - vous consultez actuellement cette page via une connexion non chiffrée (http://), votre navigateur ne prend donc pas en charge cette fonctionnalité ici.',
    'push_switch_label' => 'Notifications push',
    'push_enable_button' => 'Activer les notifications push',
    'push_disable_button' => 'Désactiver les notifications push',
    'push_error' => 'Impossible de modifier l\'état des notifications push. Veuillez réessayer.',

];
