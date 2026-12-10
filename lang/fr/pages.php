<?php

return [

    // Bejelentkezett kezdőoldal (/home): első lépések, amíg a usernek nincs monitorja.
    'home_page' => [
        'greeting' => 'Bonjour, :name !',
        'lead' => 'Commençons par votre premier site surveillé : quelques clics, et nous vous prévenons s\'il tombe.',
        'first_title' => 'Ajoutez votre premier site',
        'first_text' => 'Saisissez son adresse, la première vérification s\'exécute immédiatement. Les alertes sont envoyées à l\'adresse e-mail de votre compte.',
        'first_cta' => 'Créer votre premier moniteur',
        'next_title' => 'Étapes suivantes',
        'done' => 'Fait',
        'step_channel_title' => 'Autres canaux d\'alerte',
        'step_channel_text' => 'Telegram, Slack, Discord, un webhook ou l\'adresse e-mail d\'un collègue, pour que les alertes ne passent pas inaperçues.',
        'step_channel_cta' => 'Canaux',
        'step_status_title' => 'Page d\'état publique',
        'step_status_text' => 'Une page pour vos clients où ils voient si votre service fonctionne.',
        'step_status_cta' => 'Pages d\'état',
        'step_billing_title' => 'Données de facturation',
        'step_billing_text' => 'En tant que particulier ou entreprise (avec numéro fiscal) : elles figurent sur vos factures.',
        'step_billing_cta' => 'Données de facturation',
        'tile_profile' => 'Votre nom et votre photo de profil.',
        'tile_account' => 'Paramètres du compte, export des données, suppression du compte.',
        'tile_subscription' => 'Votre offre et le paiement.',
        'tile_support' => 'Signaler un problème et obtenir de l\'aide.',
    ],

    // Nyitóoldal: a lorem ipsum helyőrzők, a valódi bemutatkozó szöveg váltja őket.
    'welcome' => [
        'title' => 'Sois le premier informé quand ton site tombe',
        'lead' => 'Surveille sites web et API au même endroit : disponibilité, expiration SSL et domaine, SEO, accessibilité et liens cassés, avec alertes instantanées et page de statut publique pour tes clients.',
        'about_title' => 'Plus qu\'un simple moniteur de disponibilité',
        'about_text_1' => 'Nous ne vérifions pas seulement que ton site répond. Nous réalisons des audits réguliers (SEO, accessibilité, en-têtes de sécurité, liens cassés) et les résumons en un score de santé de 0 à 100.',
        'about_text_2' => 'Pensé aussi pour les agences : un seul tableau de bord montre les sites de tous tes clients (combien sont sains, combien ont des avertissements), et une page de statut publique te permet d\'informer tes clients avant qu\'ils ne demandent.',
        'feature_1_title' => 'Alerte instantanée',
        'feature_1_text' => 'E-mail, Telegram, Slack, Discord ou webhook : nous te prévenons après deux vérifications échouées d\'affilée, et aussi quand tout refonctionne.',
        'feature_2_title' => 'Expirations à temps',
        'feature_2_text' => 'Nous t\'avertissons 30, 14, 7 et 1 jours avant l\'expiration de ton certificat SSL ou de ton domaine, pour qu\'un certificat expiré ne te surprenne jamais.',
        'feature_3_title' => 'Page de statut pour les clients',
        'feature_3_text' => 'Une page publique (ou protégée par mot de passe) avec des barres de disponibilité sur 90 jours et les horaires des incidents, sans détails internes.',
        'cta_title' => 'Essaie gratuitement : deux moniteurs, dès l\'inscription.',
        'cta_home' => 'Aller à l\'accueil',
    ],

];
