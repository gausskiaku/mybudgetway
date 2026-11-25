<?php

namespace App\Modules\Scenarios\Exceptions;

use RuntimeException;

/**
 * An applied scenario is part of the plan; applying it again would stack
 * its changes a second time.
 */
class ScenarioAlreadyApplied extends RuntimeException {}
