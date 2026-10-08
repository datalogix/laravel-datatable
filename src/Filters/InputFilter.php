<?php

namespace Datalogix\DataTable\Filters;

/**
 * A text box: it matches values that contain what was typed, like a filterable() column's, unless told
 * otherwise (->like(LikeMode::StartsWith), ->like(null) for an exact match, ->fullText()).
 */
class InputFilter extends Filter
{
    protected function configure(): static
    {
        return $this->like(LikeMode::Any);
    }
}
