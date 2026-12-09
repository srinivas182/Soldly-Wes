<?php

namespace App\Domain\Feeds\Transports;

use RuntimeException;

/** The receiving server couldn't be reached or refused the file; the message is plain English. */
class FeedDeliveryFailed extends RuntimeException {}
