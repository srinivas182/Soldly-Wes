<?php

namespace App\Domain\Ads\Platforms;

use RuntimeException;

/** The ad platform refused or couldn't be reached. */
class AdsFailed extends RuntimeException {}
