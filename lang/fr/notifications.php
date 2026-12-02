<?php

return [
    'title' => 'Notifications et partage de position',
    'nav_label' => 'Notifications et partage de position',
    'bell_label' => 'Notifications',
    'settings_intro' => 'Vous retrouverez vos notifications récentes sous l\'icône de cloche ci-dessus - ici, vous pouvez activer ou désactiver les fonctions en arrière-plan (notifications push, partage de position).',
    'empty_recent' => 'Vous n\'avez aucune nouvelle notification.',
    'mark_all_read' => 'Tout marquer comme lu',

    'push_title' => 'Notifications push',
    'push_intro' => 'Soyez averti des nouveaux messages et événements dans votre navigateur, même lorsque le site n\'est pas ouvert.',
    'push_not_configured' => 'Les notifications push nécessitent que les clés VITE_FIREBASE_* soient configurées, ce qui n\'est actuellement pas le cas.',
    'push_denied' => 'Vous avez bloqué les notifications pour ce site dans votre navigateur - pour les activer, réinitialisez l\'autorisation dans les paramètres du site de votre navigateur.',
    'push_browser_hint' => 'Après la désactivation, nous n’envoyons plus de notifications push à cet appareil, mais l’autorisation du navigateur reste active : vous pouvez la retirer complètement via l’icône du cadenas à côté de la barre d’adresse.',
    'push_unsupported' => 'Les notifications push nécessitent une connexion sécurisée (HTTPS) - vous consultez actuellement cette page via une connexion non chiffrée (http://), votre navigateur ne prend donc pas en charge cette fonctionnalité ici.',
    'push_switch_label' => 'Notifications push',
    'push_enable_button' => 'Activer les notifications push',
    'push_disable_button' => 'Désactiver les notifications push',
    'push_error' => 'Impossible de modifier l\'état des notifications push. Veuillez réessayer.',

    'new_match_title' => 'Nouveau match !',
    'new_match_body' => ':name vient de matcher avec vous - consultez vos messages !',

    'new_message_title' => 'Nouveau message - :name',
    'new_message_body' => 'Ouvrez la conversation pour répondre.',
];
