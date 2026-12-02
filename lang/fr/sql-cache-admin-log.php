<?php

// Az SQL/cache admin napló (admin.db-log.*, admin.cache-log.*) szövegei.

return [
    'db_logs_desc' => 'Suivre les exécutions SQL, les hydratations et les vitesses des instructions.',
    'cache_logs_desc' => 'Inspecter les mutations de cache internes, les succès, les échecs et les purges.',
    'view_logs' => 'Voir les journaux',
    'timestamp' => 'Horodatage',
    'method' => 'Méthode',
    'uri' => 'URI cible',
    'action' => 'Couche d\'action',
    'duration' => 'Durée',
    'queries_count' => 'Nombre de requêtes',
    'connections' => 'Connexions',
    'clear_all' => 'Tout supprimer',
    'clear_all_confirm' => 'Supprimer définitivement toutes les entrées de ce journal ? Cette action est irréversible et vide aussi l\'autre journal partageant ce stockage (le journal des requêtes base de données et le journal de cache affichent les mêmes enregistrements).',
    'cleared' => ':count entrées supprimées.',
    'cache_count' => 'Mutations de cache',
    'details' => 'Spécifications détaillées du profil',
    'bindings' => 'Liaisons',
    'operation' => 'Opération',
    'key' => 'Clé de cache',
    'tags' => 'Tags associés',
    'back' => 'Retour à la liste',
    'empty' => 'Aucune trace de requête détectée pour le moment.',
];
