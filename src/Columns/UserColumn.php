<?php

namespace Datalogix\DataTable\Columns;

class UserColumn extends Column
{
    protected function configure(): static
    {
        return $this->view($this->resolveView());
    }
}
