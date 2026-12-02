<?php

namespace App\Enums;

/**
 * Egy GDPR adatexport (App\Models\AccountExport) életciklusa.
 */
enum AccountExportStatus: string
{
    /** Kérve, a job még nem indult el. */
    case Pending = 'pending';

    /** A GenerateAccountExportJob épp írja a fájlt. */
    case Processing = 'processing';

    /** A fájl elkészült és a lejáratig letölthető. */
    case Ready = 'ready';

    /** A job minden próbálkozása elbukott, a user újra kérheti. */
    case Failed = 'failed';
}
