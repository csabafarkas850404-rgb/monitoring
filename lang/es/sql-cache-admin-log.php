<?php

// Az SQL/cache admin napló (admin.db-log.*, admin.cache-log.*) szövegei.

return [
    'db_logs_desc' => 'Seguimiento de ejecuciones SQL, hidrataciones y velocidades de las sentencias.',
    'cache_logs_desc' => 'Inspeccionar las mutaciones internas de caché, aciertos, fallos y vaciados.',
    'view_logs' => 'Ver registros',
    'timestamp' => 'Marca de tiempo',
    'method' => 'Método',
    'uri' => 'URI de destino',
    'action' => 'Capa de acción',
    'duration' => 'Duración',
    'queries_count' => 'Número de consultas',
    'connections' => 'Conexiones',
    'clear_all' => 'Eliminar todo',
    'clear_all_confirm' => '¿Eliminar permanentemente todas las entradas de este registro? Esta acción no se puede deshacer y también vacía el otro registro que comparte este almacenamiento (el registro de consultas de base de datos y el de caché muestran los mismos registros).',
    'cleared' => ':count entradas eliminadas.',
    'cache_count' => 'Mutaciones de caché',
    'details' => 'Especificaciones detalladas del perfil',
    'bindings' => 'Vinculaciones',
    'operation' => 'Operación',
    'key' => 'Clave de caché',
    'tags' => 'Etiquetas asociadas',
    'back' => 'Volver a la lista',
    'empty' => 'Aún no se ha detectado ninguna traza de solicitud.',
];
