<?php

// Az SQL/cache admin napló (admin.db-log.*, admin.cache-log.*) szövegei.

return [
    'db_logs_desc' => 'Track SQL executions, hydrations, and statement speeds.',
    'cache_logs_desc' => 'Inspect internal caching mutations, hits, misses, and flushes.',
    'view_logs' => 'View Logs',
    'timestamp' => 'Timestamp',
    'method' => 'Method',
    'uri' => 'Target URI',
    'action' => 'Action Layer',
    'duration' => 'Duration',
    'queries_count' => 'Query Count',
    'connections' => 'Connections',
    'clear_all' => 'Delete all',
    'clear_all_confirm' => 'Delete all entries in this log permanently? This cannot be undone, and also clears the other log sharing this storage (DB query log and Cache log show the same underlying records).',
    'cleared' => ':count entries deleted.',
    'cache_count' => 'Cache Mutations',
    'details' => 'Detailed Profile Specs',
    'bindings' => 'Bindings',
    'operation' => 'Operation',
    'key' => 'Cache Key',
    'tags' => 'Associated Tags',
    'back' => 'Return to List',
    'empty' => 'No request traces detected yet.',
];
