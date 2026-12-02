<?php

namespace App\Exceptions;

use Exception;

/**
 * Az admin "Hibabejelentő teszt" oldal (AdminTestErrorReporterController)
 * szándékosan dobott kivétele. Külön osztály, hogy a hibák az admin
 * hibalistában felismerhetők legyenek, és a GITHUB_DISPATCH_EXCLUDE_EXCEPTIONS
 * listával kizárható legyen az automatikus Claude-javításból (lásd
 * config/services.php) - egy teszt-hibára ne induljon PR-készítés.
 */
class ErrorReporterTestException extends Exception {}
