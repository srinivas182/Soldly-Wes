<?php

namespace App\Domain\Ai;

use RuntimeException;

/** Something went wrong with the AI; the message is safe to show to the user. */
class AiException extends RuntimeException {}
