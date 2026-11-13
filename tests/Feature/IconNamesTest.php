<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\FileColumn;
use Datalogix\DataTable\Tests\TestCase;
use ReflectionClassConstant;
use Symfony\Component\Finder\Finder;
use TALLKit\Facades\TALLKit;
use TALLKit\TALLKitServiceProvider;

/**
 * Every icon name the package writes resolves without the network: tallkit ships it, or it is one of the MDI icons
 * below, which tallkit fetches the first time it shows one. A name no collection has renders nothing, silently.
 */
class IconNamesTest extends TestCase
{
    /**
     * MDI names tallkit doesn't ship and fetches on first use: without the network, the test can't check them.
     */
    protected const FETCHED_MDI_ICONS = ['download', 'upload', 'filter-off-outline', 'view-column', 'star', 'star-outline'];

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), TALLKitServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('tallkit.icon.fetch', false);
    }

    public function test_every_icon_name_resolves_or_is_a_known_mdi_icon(): void
    {
        $names = array_unique([...$this->viewIconNames(), ...$this->classIconNames()]);
        $lookup = TALLKit::iconLookup($names, fetch: false);

        foreach ($names as $name) {
            $this->assertTrue(
                $lookup[$name]['status'] === 'found' || in_array($name, static::FETCHED_MDI_ICONS, true),
                "The icon [{$name}] is neither shipped by tallkit nor a known MDI icon.",
            );
        }
    }

    public function test_the_icon_names_are_found_in_the_views(): void
    {
        $this->assertEqualsCanonicalizing(
            ['filter-off-outline', 'chevron-left', 'chevron-right', 'download', 'upload', 'view-column', 'refresh', 'minus', 'check', 'close', 'star', 'star-outline'],
            $this->viewIconNames(),
        );
    }

    /**
     * Literal names: an icon="..." attribute, and the quoted names in a <tk:icon>'s name.
     *
     * @return array<int, string>
     */
    protected function viewIconNames(): array
    {
        $names = [];

        foreach (Finder::create()->files()->in(__DIR__.'/../../resources/views')->name('*.blade.php') as $file) {
            $contents = $file->getContents();

            preg_match_all('/(?<![\w:-])icon="([a-z0-9:-]+)"/', $contents, $matches);
            array_push($names, ...$matches[1]);

            preg_match_all('/<tk:icon\b.*?(?<![\w-])name="(.*?)"/s', $contents, $matches);

            foreach ($matches[1] as $name) {
                // A bound name keeps the literal names it picks between ($filled ? 'star' : 'star-outline').
                preg_match_all("/'([a-z0-9:-]+)'/", $name, $quoted);
                array_push($names, ...(preg_match('/^[a-z0-9:-]+$/', $name) ? [$name] : $quoted[1]));
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @return array<int, string>
     */
    protected function classIconNames(): array
    {
        $extensions = array_merge(...array_values((new ReflectionClassConstant(FileColumn::class, 'ICONS_BY_EXTENSION'))->getValue()));
        $file = FileColumn::make('file');

        return [
            Action::show()->getIcon(),
            Action::edit()->getIcon(),
            Action::delete()->getIcon(),
            BulkAction::delete()->getIcon(),
            $file->resolveIcon('unknown'),
            ...array_map(fn (string $extension) => $file->resolveIcon("file.{$extension}"), $extensions),
        ];
    }
}
