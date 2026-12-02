<?php

namespace App\Services\Dataset;

use InvalidArgumentException;

/**
 * A query the agent asked for could not be run. The message is written for
 * the model so it can correct itself and try again.
 */
class DatasetQueryException extends InvalidArgumentException {}
