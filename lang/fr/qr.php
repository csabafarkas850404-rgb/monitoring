<?php

return [

    'title' => 'Inviter avec un code QR',
    'confirm_question' => 'Êtes-vous sûr de vouloir utiliser un code QR ?',
    'confirm_limit_reached' => 'Vous avez atteint la limite quotidienne de codes QR, vous ne pouvez plus en utiliser aujourd\'hui.',
    'confirm_monthly_limit_reached' => 'Vous avez atteint la limite mensuelle de codes QR, vous ne pouvez plus en utiliser avant le mois prochain.',
    'remaining_daily' => 'Restant aujourd\'hui : :count',
    'remaining_monthly' => 'Restant ce mois-ci : :count',
    'remaining_monthly_unlimited' => 'Restant ce mois-ci : illimité',
    'regenerate_button' => 'Générer un nouveau code QR',
    'confirm_back' => 'Retour à l\'accueil',
    'confirm_button' => 'Oui, donnez-moi le code QR',

    'generate_failed_unexpected' => 'Une erreur inattendue s\'est produite lors de la génération du code QR.',
    'login_required' => 'Veuillez vous connecter ou vous inscrire pour accepter le code QR !',
    'accept_success' => 'Vous avez accepté l\'invitation avec succès !',
    'accept_title' => 'Invitation QR',
    'accept_question' => ':name vous a invité à vous connecter. Acceptez-vous ?',
    'accept_button' => 'Accepter',
    'accept_own_code' => 'C\'est votre propre code QR - montrez-le à la personne avec qui vous souhaitez vous connecter.',
    'already_connected' => 'Vous êtes déjà connecté avec cet utilisateur.',
    'cannot_accept_own' => 'Vous ne pouvez pas accepter votre propre invitation.',
    'cannot_connect_user' => 'Une connexion ne peut pas être créée avec cet utilisateur.',
    'accept_failed_unexpected' => 'Une erreur inattendue s\'est produite lors du traitement du code QR.',

    'errors' => [
        'daily_limit_reached' => 'Vous avez atteint votre limite quotidienne de génération de codes QR (:limit).',
        'monthly_limit_reached' => 'Vous avez atteint votre limite mensuelle de génération de codes QR (:limit).',
        'invalid_code' => 'Le code QR est invalide, ou a déjà expiré/été utilisé.',
    ],

];
