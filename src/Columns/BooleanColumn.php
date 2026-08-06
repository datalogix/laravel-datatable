<?php

namespace Datalogix\DataTable\Columns;

class BooleanColumn extends Column
{
    protected function configure(): static
    {
        return $this->view($this->resolveView());
    }
}
