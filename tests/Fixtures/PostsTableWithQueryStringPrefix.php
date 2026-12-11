<?php

namespace Datalogix\DataTable\Tests\Fixtures;

class PostsTableWithQueryStringPrefix extends PostsTable
{
    protected function dataTableQueryStringPrefix(): ?string
    {
        return 'orders_';
    }
}
