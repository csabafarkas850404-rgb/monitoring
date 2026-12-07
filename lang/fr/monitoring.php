<?php

return [
    'validation' => [
        'public_url' => [
            'invalid' => 'Saisis une adresse http:// ou https:// valide.',
            'scheme' => 'Seules les adresses http:// et https:// peuvent être surveillées.',
            'port' => 'Ce port n\'est pas autorisé (80, 443, 8080 et 8443 sont possibles).',
            'private' => 'Les adresses de réseau interne ou privé ne peuvent pas être surveillées.',
        ],
    ],
    'errors' => [
        'timeout' => 'Délai dépassé : le serveur n\'a pas répondu à temps.',
        'dns_failure' => 'Le domaine ne peut pas être résolu (erreur DNS).',
        'connection_refused' => 'Le serveur a refusé la connexion.',
        'ssl_error' => 'Erreur SSL/TLS : le certificat est invalide ou la connexion sécurisée ne peut pas être établie.',
        'connection_failed' => 'Impossible de se connecter au serveur.',
        'unexpected_status' => 'Code de statut HTTP inattendu : :detail.',
        'keyword_not_found' => 'Le mot-clé attendu est introuvable sur la page.',
        'unsafe_target' => 'Cette cible ne peut pas être surveillée (adresse interne ou interdite).',
        'response_too_large' => 'La réponse est trop volumineuse.',
        'too_many_redirects' => 'Trop de redirections.',
        'dns_unresolvable' => 'Le domaine n\'a aucun enregistrement A ou AAAA.',
        'unknown' => 'Erreur inconnue.',
    ],
    'alerts' => [
        'greeting' => 'Bonjour :name !',
        'action' => 'Ouvrir le moniteur',
        'down' => [
            'subject' => ':monitor est inaccessible',
            'heading' => 'Panne détectée',
            'intro' => ':monitor (:target) est inaccessible.',
            'cause' => 'Cause : :cause',
            'since' => 'Début de la panne : :time',
        ],
        'recovered' => [
            'subject' => ':monitor est de nouveau accessible',
            'heading' => 'De nouveau en ligne',
            'intro' => ':monitor (:target) est de nouveau accessible.',
            'duration' => 'Durée de la panne : :duration.',
        ],
        'ssl' => [
            'subject' => 'Le certificat SSL expire dans :days jours : :monitor',
            'heading' => 'Certificat SSL bientôt expiré',
            'intro' => 'Le certificat SSL de :monitor (:target) expire dans :days jours (:date).',
            'outro' => 'Renouvelle-le à temps, sinon les navigateurs afficheront un avertissement à tes visiteurs.',
        ],
        'domain' => [
            'subject' => 'Le domaine expire dans :days jours : :monitor',
            'heading' => 'Domaine bientôt expiré',
            'intro' => 'Le domaine de :monitor (:target) expire dans :days jours (:date).',
            'outro' => 'Renouvelle le domaine chez ton registraire, sinon le site peut devenir inaccessible.',
        ],
    ],
];
