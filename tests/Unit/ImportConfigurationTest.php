<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\UpsertStrategy;
use Datalogix\DataTable\Tests\TestCase;

class ImportConfigurationTest extends TestCase
{
    public function test_the_primary_key_is_always_excluded_regardless_of_only(): void
    {
        $config = new ImportConfiguration(
            [TextColumn::make('id'), TextColumn::make('title'), TextColumn::make('slug')],
            fn (): string => 'id',
        );

        $config->only(['id', 'title']);

        $this->assertSame(['title'], array_keys($config->fields()));
    }

    public function test_the_primary_key_is_always_excluded_regardless_of_except(): void
    {
        $config = new ImportConfiguration(
            [TextColumn::make('id'), TextColumn::make('title'), TextColumn::make('slug')],
            fn (): string => 'id',
        );

        $config->except(['slug']);

        $this->assertSame(['title'], array_keys($config->fields()));
    }

    public function test_only_restricts_fields_to_the_given_names(): void
    {
        $config = new ImportConfiguration([
            TextColumn::make('title'),
            TextColumn::make('slug'),
        ]);

        $config->only(['slug']);

        $this->assertSame(['slug'], array_keys($config->fields()));
    }

    public function test_except_removes_the_given_names(): void
    {
        $config = new ImportConfiguration([
            TextColumn::make('title'),
            TextColumn::make('slug'),
        ]);

        $config->except(['slug']);

        $this->assertSame(['title'], array_keys($config->fields()));
    }

    public function test_primary_key_returns_null_without_a_resolver(): void
    {
        $config = new ImportConfiguration([TextColumn::make('title')]);

        $this->assertNull($config->primaryKey());
    }

    public function test_chunk_size_defaults_from_config_and_is_clamped_to_a_minimum_of_one(): void
    {
        config(['datatable.import.chunk_size' => 0]);

        $config = new ImportConfiguration;

        $this->assertSame(1, $config->getChunkSize());
    }

    public function test_chunk_size_uses_the_configured_default_when_positive(): void
    {
        config(['datatable.import.chunk_size' => 50]);

        $config = new ImportConfiguration;

        $this->assertSame(50, $config->getChunkSize());
    }

    public function test_the_explicit_chunk_size_setter_is_also_clamped_to_a_minimum_of_one(): void
    {
        $config = new ImportConfiguration;

        $config->chunkSize(-5);

        $this->assertSame(1, $config->getChunkSize());
    }

    public function test_the_explicit_chunk_size_setter_accepts_a_valid_size(): void
    {
        $config = new ImportConfiguration;

        $config->chunkSize(25);

        $this->assertSame(25, $config->getChunkSize());
    }

    public function test_upsert_configures_strategy_keys_columns_and_fast_flag_together(): void
    {
        $config = new ImportConfiguration;

        $config->upsert(uniqueBy: ['email'], updateColumns: ['title', 'slug'], fast: true);

        $this->assertSame(UpsertStrategy::Upsert, $config->strategy());
        $this->assertSame(['email'], $config->upsertKeys());
        $this->assertSame(['title', 'slug'], $config->upsertColumns());
        $this->assertTrue($config->isFastUpsert());
    }

    public function test_upsert_defaults_update_columns_to_null_and_fast_to_false(): void
    {
        $config = new ImportConfiguration;

        $config->upsert(uniqueBy: ['email']);

        $this->assertSame(UpsertStrategy::Upsert, $config->strategy());
        $this->assertSame(['email'], $config->upsertKeys());
        $this->assertNull($config->upsertColumns());
        $this->assertFalse($config->isFastUpsert());
    }

    public function test_strategy_defaults_to_create_only(): void
    {
        $config = new ImportConfiguration;

        $this->assertSame(UpsertStrategy::CreateOnly, $config->strategy());
        $this->assertSame([], $config->upsertKeys());
    }

    public function test_authorized_returns_true_when_no_callback_is_set(): void
    {
        $config = new ImportConfiguration;

        $this->assertTrue($config->authorized());
    }

    public function test_authorized_delegates_to_the_configured_callback_with_its_arguments(): void
    {
        $config = new ImportConfiguration;
        $received = null;

        $config->authorize(function ($user) use (&$received) {
            $received = $user;

            return $user === 'admin';
        });

        $this->assertTrue($config->authorized('admin'));
        $this->assertSame('admin', $received);
        $this->assertFalse($config->authorized('guest'));
    }

    public function test_field_adds_a_brand_new_field_not_derived_from_any_column(): void
    {
        $config = new ImportConfiguration([TextColumn::make('title')]);

        $config->field('email', fn ($field) => $field->required());

        $fields = $config->fields();

        $this->assertArrayHasKey('email', $fields);
        $this->assertTrue($fields['email']->isRequired());
    }

    public function test_field_mutates_an_existing_field_in_place_instead_of_replacing_it(): void
    {
        $config = new ImportConfiguration([TextColumn::make('title', 'Post Title')]);

        $config->field('title', fn ($field) => $field->required());

        $field = $config->findField('title');

        // The column-derived label survives, proving it's the SAME field instance, get-or-create.
        $this->assertSame('Post Title', $field->getLabel());
        $this->assertTrue($field->isRequired());
    }

    public function test_field_without_a_callback_still_creates_or_keeps_the_field(): void
    {
        $config = new ImportConfiguration;

        $config->field('email');

        $this->assertArrayHasKey('email', $config->fields());
    }

    public function test_with_mount_state_stores_the_given_properties(): void
    {
        $config = new ImportConfiguration;

        $config->withMountState(['foo' => 'bar']);

        $this->assertSame(['foo' => 'bar'], $config->mountStateProperties());
    }

    public function test_find_field_returns_null_for_an_unknown_field(): void
    {
        $config = new ImportConfiguration;

        $this->assertNull($config->findField('unknown'));
    }
}
