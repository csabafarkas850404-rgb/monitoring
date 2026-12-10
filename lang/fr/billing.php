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

    'customer_type_label' => 'Type de client',
    'customer_type_individual' => 'Particulier',
    'customer_type_company' => 'Entreprise',
    'name_label_individual' => 'Nom',
    'name_label_company' => 'Raison sociale',
    'tax_number_label' => 'Numéro fiscal / de TVA',
    'tax_number_help_hu' => 'Numéro fiscal hongrois, p. ex. 12345678-1-42 (obligatoire pour les entreprises ; figure sur la facture).',
    'tax_number_help_eu' => 'Numéro de TVA intracommunautaire avec préfixe pays, p. ex. DE123456789. Il est vérifié en direct via VIES ; s\'il est valide, la facture est émise sans TVA en autoliquidation.',
    'tax_number_help_us' => 'EIN américain, p. ex. 12-3456789 (facultatif).',
    'tax_number_help_au' => 'ABN australien, 11 chiffres (facultatif).',
    'tax_number_help_other' => 'Identifiant fiscal (facultatif, figure sur la facture).',
    'tax_number' => [
        'required_hu' => 'Le numéro fiscal est obligatoire pour les entreprises hongroises.',
        'invalid_hu' => 'Numéro fiscal hongrois invalide (format 12345678-1-42 ; la clé de contrôle est vérifiée aussi).',
        'invalid_eu' => 'Numéro de TVA invalide : saisissez-le avec le préfixe pays, p. ex. DE123456789.',
        'invalid_us' => 'EIN invalide, le format est 12-3456789.',
        'invalid_au' => 'ABN invalide (11 chiffres, la somme de contrôle ne correspond pas).',
        'vies_invalid' => 'VIES indique que ce numéro de TVA n\'est pas valide.',
        'reverse_charge_notice' => 'Votre numéro de TVA a été confirmé (VIES) : vos factures sont émises sans TVA en autoliquidation.',
        'vies_unavailable_notice' => 'VIES n\'a pas pu confirmer votre numéro de TVA pour le moment ; les factures sont donc émises avec TVA. Enregistrez de nouveau vos données plus tard et nous le revérifierons.',
        'verified_hint' => 'Confirmé par VIES : autoliquidation.',
    ],

    'vat_revoked' => [
        'subject' => 'Votre numéro de TVA n\'est plus valide',
        'intro' => 'Selon le contrôle VIES, le numéro de TVA :number n\'est plus valide.',
        'consequence' => 'L\'autoliquidation ne s\'applique donc plus : vos prochaines factures incluront la TVA. Si votre numéro est valide ou si vous en avez un nouveau, saisissez-le dans vos données de facturation et nous le confirmerons de nouveau.',
        'action' => 'Données de facturation',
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
