<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Export\ExportConfiguration;
use Datalogix\DataTable\Tests\TestCase;

class ExportConfigurationTest extends TestCase
{
    public function test_it_allows_every_column_when_neither_only_nor_except_are_set(): void
    {
        $config = new ExportConfiguration;

        $this->assertTrue($config->isColumnExportable('title'));
        $this->assertTrue($config->isColumnExportable('anything'));
    }

    public function test_only_restricts_exportable_columns_to_the_given_list(): void
    {
        $config = (new ExportConfiguration)->only(['title']);

        $this->assertTrue($config->isColumnExportable('title'));
        $this->assertFalse($config->isColumnExportable('slug'));
    }

    public function test_except_excludes_the_given_columns(): void
    {
        $config = (new ExportConfiguration)->except(['slug']);

        $this->assertTrue($config->isColumnExportable('title'));
        $this->assertFalse($config->isColumnExportable('slug'));
    }

    public function test_when_both_only_and_except_are_set_except_wins_for_overlapping_columns(): void
    {
        // Source checks `only` first (returns false early if not in `only`), but for a
        // column that IS in `only`, it then falls through to the `except` check, so
        // `except` has the final say for any column present in both lists.
        $config = (new ExportConfiguration)->only(['title', 'slug'])->except(['slug']);

        $this->assertTrue($config->isColumnExportable('title'));
        $this->assertFalse($config->isColumnExportable('slug'));
        $this->assertFalse($config->isColumnExportable('other'));
    }

    public function test_chunk_size_clamps_to_a_minimum_of_one(): void
    {
        $config = new ExportConfiguration;

        $config->chunkSize(0);
        $this->assertSame(1, $config->getChunkSize());

        $config->chunkSize(-5);
        $this->assertSame(1, $config->getChunkSize());

        $config->chunkSize(10);
        $this->assertSame(10, $config->getChunkSize());
    }

    public function test_chunk_size_defaults_from_config_and_is_clamped_there_too(): void
    {
        config(['datatable.export.chunk_size' => 0]);

        $config = new ExportConfiguration;

        $this->assertSame(1, $config->getChunkSize());
    }

    public function test_chunk_size_defaults_to_the_configured_value_when_positive(): void
    {
        config(['datatable.export.chunk_size' => 250]);

        $config = new ExportConfiguration;

        $this->assertSame(250, $config->getChunkSize());
    }

    public function test_async_clamps_the_threshold_to_a_minimum_of_one(): void
    {
        $config = new ExportConfiguration;

        $config->async(0);
        $this->assertSame(1, $config->asyncThreshold());

        $config->async(-100);
        $this->assertSame(1, $config->asyncThreshold());

        $config->async(500);
        $this->assertSame(500, $config->asyncThreshold());
    }

    public function test_async_threshold_is_null_until_async_is_called(): void
    {
        $config = new ExportConfiguration;

        $this->assertNull($config->asyncThreshold());
    }

    public function test_authorized_is_true_by_default_when_no_callback_is_configured(): void
    {
        $config = new ExportConfiguration;

        $this->assertTrue($config->authorized());
        $this->assertTrue($config->authorized('anything', 'goes'));
    }

    public function test_authorize_casts_the_callbacks_return_value_to_bool(): void
    {
        $config = (new ExportConfiguration)->authorize(fn () => 1);
        $this->assertTrue($config->authorized());

        $config = (new ExportConfiguration)->authorize(fn () => 0);
        $this->assertFalse($config->authorized());

        $config = (new ExportConfiguration)->authorize(fn () => null);
        $this->assertFalse($config->authorized());

        $config = (new ExportConfiguration)->authorize(fn () => 'non-empty');
        $this->assertTrue($config->authorized());
    }

    public function test_authorized_passes_through_whatever_arguments_it_receives_to_the_callback(): void
    {
        $seen = null;
        $config = (new ExportConfiguration)->authorize(function (...$args) use (&$seen) {
            $seen = $args;

            return true;
        });

        $config->authorized('user', ['role' => 'admin'], 42);

        $this->assertSame(['user', ['role' => 'admin'], 42], $seen);
    }

    public function test_mount_state_properties_defaults_to_an_empty_array(): void
    {
        $config = new ExportConfiguration;

        $this->assertSame([], $config->mountStateProperties());
    }

    public function test_with_mount_state_stores_the_given_properties(): void
    {
        $config = (new ExportConfiguration)->withMountState(['perPage' => 25, 'search' => 'foo']);

        $this->assertSame(['perPage' => 25, 'search' => 'foo'], $config->mountStateProperties());
    }
}
