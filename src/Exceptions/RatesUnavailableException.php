<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory\Exceptions;

use DomainException;

/**
 * No official rate is known for this date or amount. No figure is guessed.
 */
final class RatesUnavailableException extends DomainException {}
