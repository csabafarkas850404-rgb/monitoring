<?php

return [

    'title' => 'Coordonnées de facturation',
    'my_invoices' => 'Mes factures',
    'edit_description' => 'Ces informations apparaîtront sur vos factures émises. Le paiement ne peut démarrer avec succès en même temps que l\'obligation de facturation que si chaque champ requis ici est renseigné.',
    'name_label' => 'Nom / raison sociale',
    'email_label' => 'Email de facturation',
    'country_label' => 'Pays',
    'post_code_label' => 'Code postal',
    'city_label' => 'Ville',
    'address_line_label' => 'Adresse (rue, numéro)',
    'state_label' => 'État (US)',
    'state_placeholder' => 'Sélectionnez un état...',
    'save_button' => 'Enregistrer',
    'saved' => 'Vos coordonnées de facturation ont été enregistrées.',
    'address_required_before_checkout' => 'Veuillez renseigner vos coordonnées de facturation avant de choisir un forfait - nous poursuivrons le paiement une fois enregistrées.',
    'invoice_item_unit_piece' => 'pce',
    'back_to_payment' => 'Voir les forfaits',
    'no_invoices' => 'Vous n\'avez encore aucune facture.',
    'invoice_number_header' => 'Numéro de facture',
    'view_link' => 'Voir',
    'download_link' => 'Télécharger',

    'credit_note_reason_voluntary_refund' => 'Remboursement volontaire - le montant total de la période de facturation a été remboursé.',

    'credit_note_reason_statutory_withdrawal' => 'Rétractation légale - le montant total payé a été remboursé.',
    'credit_note_reason_external_refund' => 'Remboursement - correction du montant remboursé.',
    'refund_credit_note_item_name' => 'Remboursement',

    'type_labels' => [
        'invoice' => 'Facture',
        'credit_note' => 'Avoir',
    ],

    'status_labels' => [
        'pending' => 'En attente',
        'issued' => 'Émise',
        'sent' => 'Envoyée',
        'cancelled' => 'Annulée',
        'failed' => 'Échouée',
    ],

    'errors' => [
        'invoice_creation_failed' => 'La création de la facture a échoué chez Billingo.',
        'invoice_retrieval_failed' => 'La récupération de la facture a échoué chez Billingo.',
        'customer_creation_failed' => 'La création du client a échoué chez Billingo.',
        'invoice_cancellation_failed' => 'L\'annulation de la facture a échoué chez Billingo.',
        'invoice_cancellation_document_missing' => 'La facture est déjà annulée chez Billingo, mais son document d\'annulation est introuvable - un traitement manuel est nécessaire.',
        'invoice_partial_credit_note_failed' => 'La création de l\'avoir partiel a échoué chez Billingo.',
        'invoice_pdf_failed' => 'Le téléchargement du PDF de la facture a échoué chez Billingo.',
        'invoice_public_url_failed' => 'La récupération du lien public de la facture a échoué chez Billingo.',
        'invoice_email_failed' => 'L\'envoi de la facture par email a échoué chez Billingo.',
        'cancel_unsupported_provider' => 'Le fournisseur de facturation actuel (:provider) ne prend pas en charge l\'annulation des factures.',
        'cancel_invalid_status' => 'Seule une facture émise peut être annulée (statut actuel : :status).',
        'cancel_already_in_progress' => 'L\'annulation de cette facture (#:id) est déjà en cours dans un autre processus.',
        'partial_credit_note_unsupported_provider' => 'Le fournisseur de facturation actuel (:provider) ne prend pas en charge l\'émission d\'un avoir partiel.',
    ],

];
