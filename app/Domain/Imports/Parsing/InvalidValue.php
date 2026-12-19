<?php

namespace App\Domain\Imports\Parsing;

use InvalidArgumentException;

/**
 * A cell value that could not be understood. The message is shown to the user.
 */
class InvalidValue extends InvalidArgumentException {}
