<?php

namespace App\Exceptions;

/**
 * A hivatkozott számla nem található a providernél (HTTP 404).
 */
class InvoiceNotFoundException extends InvoiceProviderException {}
