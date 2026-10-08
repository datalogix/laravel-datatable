<?php

namespace Datalogix\DataTable\Exceptions;

use RuntimeException;

/**
 * Thrown inside an export or import job between two chunks, once the user cancelled it: the job stops there
 * and cleans up, and the status stays "cancelled" (it is no failure to report).
 */
class DataTableJobCancelledException extends RuntimeException {}
