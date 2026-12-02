<?php

// Az SQL/cache admin napló (admin.db-log.*, admin.cache-log.*) szövegei.

return [
    'db_logs_desc' => 'SQL-Ausführungen, Hydrationen und Anweisungsgeschwindigkeiten verfolgen.',
    'cache_logs_desc' => 'Interne Cache-Änderungen, Treffer, Fehltreffer und Leerungen einsehen.',
    'view_logs' => 'Protokolle anzeigen',
    'timestamp' => 'Zeitstempel',
    'method' => 'Methode',
    'uri' => 'Ziel-URI',
    'action' => 'Aktionsebene',
    'duration' => 'Dauer',
    'queries_count' => 'Anzahl Abfragen',
    'connections' => 'Verbindungen',
    'clear_all' => 'Alle löschen',
    'clear_all_confirm' => 'Alle Einträge in diesem Protokoll endgültig löschen? Dies kann nicht rückgängig gemacht werden und leert auch das andere Protokoll, das denselben Speicher nutzt (DB-Abfrageprotokoll und Cache-Protokoll zeigen dieselben Datensätze).',
    'cleared' => ':count Einträge gelöscht.',
    'cache_count' => 'Cache-Änderungen',
    'details' => 'Detaillierte Profilangaben',
    'bindings' => 'Bindungen',
    'operation' => 'Vorgang',
    'key' => 'Cache-Schlüssel',
    'tags' => 'Zugehörige Tags',
    'back' => 'Zurück zur Liste',
    'empty' => 'Es wurden noch keine Anfrage-Traces erfasst.',
];
