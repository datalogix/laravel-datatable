<?php

namespace Datalogix\DataTable\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Why a queued export or import stopped, in words the user can be shown (the job's status keeps them for the
 * modal), apart from the message that goes to the log. The user message is kept untranslated: the worker
 * doesn't run in the user's locale, so the page translates it when it shows it.
 */
class DataTableJobException extends RuntimeException
{
    /**
     * @param  array<string, string>  $userMessageReplace
     */
    public function __construct(
        string $message,
        protected string $userMessage,
        protected array $userMessageReplace = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    /**
     * @return array{0: string, 1: array<string, string>} The untranslated message and its replacements, for __().
     */
    public function userMessage(): array
    {
        return [$this->userMessage, $this->userMessageReplace];
    }
}
