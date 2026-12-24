<?php

namespace App\Exceptions;

use DomainException;

/** A business rule prevented the operation. The message is shown to the user. */
class BookingException extends DomainException {}
