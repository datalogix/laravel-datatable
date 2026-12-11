<?php

namespace Datalogix\DataTable\Tests\Fixtures;

class PostsTableWithSlotsAndAttributes extends PostsTable
{
    public function render()
    {
        return view('fixtures::posts-table-with-slots-and-attributes');
    }
}
