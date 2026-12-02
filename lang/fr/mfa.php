<?php

return [
    'title' => 'Validation en deux étapes',
    'intro' => 'Les comptes administrateur nécessitent une seconde vérification pour se connecter.',
    'required' => 'Validation en deux étapes requise.',
    'methods' => [
        'email' => 'Code par e-mail',
        'totp' => 'Google Authenticator',
    ],
    'email_instructions' => 'Nous enverrons un code à usage unique à :email.',
    'email_code_instructions' => 'Saisissez le code à 6 chiffres reçu par e-mail.',
    'totp_instructions' => 'Saisissez le code à 6 chiffres affiché par Google Authenticator (ou une autre application d\'authentification).',
    'send_email' => 'Envoyer le code par e-mail',
    'resend_email' => 'Envoyer un nouveau code',
    'email_sent' => 'Nous avons envoyé le code à :email.',
    'resend_wait' => 'Vous pourrez demander un nouveau code dans :seconds secondes.',
    'code_label' => 'Code',
    'verify' => 'Vérifier',
    'invalid_code' => 'Code invalide ou expiré.',
    'locked' => 'Trop de tentatives échouées. Réessayez dans :minutes minutes.',
    'logout' => 'Se déconnecter',

    'totp_title' => 'Google Authenticator',
    'totp_setup_intro' => 'Avec une application d\'authentification, vous n\'avez pas à attendre un e-mail pour vous connecter, et elle fonctionne même si les e-mails ne sont pas disponibles.',
    'totp_step_install' => 'Installez Google Authenticator (ou une autre application TOTP, par ex. Microsoft Authenticator, 1Password) sur votre téléphone.',
    'totp_step_scan' => 'Scannez le code QR ci-dessous ou saisissez la clé manuellement.',
    'totp_step_confirm' => 'Saisissez le code à 6 chiffres affiché dans l\'application pour confirmer la configuration.',
    'totp_manual_key' => 'Clé pour la saisie manuelle :',
    'totp_enable' => 'Confirmer la configuration',
    'totp_enabled' => 'Google Authenticator a été configuré.',
    'totp_active' => 'Configuré',
    'totp_active_intro' => 'Lors de la connexion, vous pouvez vous identifier avec le code de l\'application d\'authentification.',
    'totp_disable' => 'Désactiver',
    'totp_disable_confirm' => 'Voulez-vous vraiment le désactiver ? Vous devrez ensuite vous connecter avec le code par e-mail.',
    'totp_disabled' => 'Google Authenticator a été désactivé.',

    'account_card_title' => 'Validation en deux étapes',
    'account_card_text' => 'Votre compte administrateur nécessite une seconde vérification lors de la connexion. Configurez Google Authenticator ici.',
    'account_card_link' => 'Paramètres',

    'email' => [
        'subject' => 'Code de connexion',
        'greeting' => 'Bonjour :name !',
        'intro' => 'Saisissez ce code pour terminer votre connexion :',
        'expires' => 'Le code est valable :minutes minutes et ne peut être utilisé qu\'une seule fois.',
        'outro' => 'Si vous n\'êtes pas à l\'origine de cette tentative de connexion, changez votre mot de passe et prévenez les autres administrateurs.',
    ],
];
