<?php

namespace Datalogix\DataTable\Import;

enum UpsertStrategy
{
    case CreateOnly;
    case Upsert;
}
