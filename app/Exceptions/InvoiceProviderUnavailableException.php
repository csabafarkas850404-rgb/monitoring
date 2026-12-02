<?php

namespace App\Exceptions;

/**
 * Tranziens hiba (timeout, hálózati hiba, rate limit, 5xx) - a providertől
 * kapott jel szerint egy újrapróbálkozás segíthet. A queue jobok ezt a
 * kivételt kifejezetten újrapróbálják (lásd CreateInvoiceJob), minden más
 * InvoiceProviderException-t permanensnek tekintenek és nem próbálnak újra.
 */
class InvoiceProviderUnavailableException extends InvoiceProviderException {}
