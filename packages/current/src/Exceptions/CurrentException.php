<?php

declare(strict_types=1);

namespace Current\Exceptions;

use Throwable;

/** Marker for expected Current domain exceptions, not every PHP or dependency error. */
interface CurrentException extends Throwable {}
