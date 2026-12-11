<?php

return [

    'title' => 'Profil',
    'page_description' => 'Tes informations de base (nom, type de compte, entreprise, usage, fuseau horaire) et ta photo de profil.',
    'nav_label' => 'Mon profil',

    'avatar_title' => 'Photo de profil',
    'avatar_dropzone_hint' => 'Glissez une image ici, ou cliquez pour la sélectionner',
    'avatar_zoom_label' => 'Zoom',
    'avatar_save_button' => 'Enregistrer',
    'avatar_cancel_button' => 'Annuler',
    'avatar_upload_error' => 'Impossible de charger l\'image. Veuillez réessayer.',
    'avatar_throttled' => 'Trop de tentatives. Réessaie dans :time.',
    'avatar_saved' => 'Enregistré',
    'avatar_remove_button' => 'Supprimer la photo de profil',
    'avatar_remove_confirm' => 'Voulez-vous vraiment supprimer votre photo de profil ? La première lettre de votre nom sera affichée à la place.',
    'avatar_removed' => 'Votre photo de profil a été supprimée.',

    'name_label' => 'Nom',
    'account_type_label' => 'Type de compte',
    'account_type_individual' => 'Particulier',
    'account_type_company' => 'Entreprise',
    'company_name_label' => 'Nom de l\'entreprise',
    'website_label' => 'Site web',
    'website_company_label' => 'Site web de l\'entreprise',
    'website_hint' => 'Adresse complète, p. ex. https://exemple.fr',
    'company_size_label' => 'Taille de l\'entreprise',
    'job_title_label' => 'Fonction',
    'use_case_label' => 'Usage prévu',
    'timezone_label' => 'Fuseau horaire',
    'timezone_hint' => 'Les heures (pannes, notifications, vérifications) sont affichées dans ce fuseau horaire. La valeur par défaut du système (:default) est présélectionnée. Les limites de mois du rapport mensuel suivent le fuseau horaire du système.',
    'not_specified' => '– Non renseigné –',

    'company_size' => [
        '1' => 'Moi seul',
        '2_10' => '2 à 10 personnes',
        '11_50' => '11 à 50 personnes',
        '51_200' => '51 à 200 personnes',
        '201_plus' => 'Plus de 200 personnes',
    ],

    'use_case' => [
        'own_websites' => 'Mes propres sites web',
        'client_websites' => 'Sites web de clients',
        'saas_product' => 'Produit SaaS',
        'ecommerce' => 'Boutique en ligne',
        'other' => 'Autre',
    ],

    'save_button' => 'Enregistrer',
    'profile_updated' => 'Votre profil a été mis à jour.',
    'monthly_report_label' => 'Recevoir le rapport mensuel par e-mail',
    'monthly_report_hint' => 'Le résumé du rapport mensuel des forfaits agence (Premium, Platinum), le 1er de chaque mois. Désactivé, le rapport reste disponible sur le site.',
];
