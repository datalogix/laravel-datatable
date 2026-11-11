<?php

namespace Datalogix\DataTable\Exceptions;

use LogicException;

/**
 * A row the import refuses on purpose (its key matches a record outside of the table...): an expected outcome
 * that goes to the error report, not to the log.
 */
class ImportRowRejectedException extends LogicException {}
