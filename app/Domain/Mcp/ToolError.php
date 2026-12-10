<?php

namespace App\Domain\Mcp;

use RuntimeException;

/** A plain-words problem with a tool call, returned to the assistant as a tool error. */
class ToolError extends RuntimeException {}
