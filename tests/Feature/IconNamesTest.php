<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\BooleanColumn;
use Datalogix\DataTable\Columns\FileColumn;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Storage;
use ReflectionProperty;
use Symfony\Component\Finder\Finder;
use TALLKit\Facades\TALLKit;
use TALLKit\TALLKit as TALLKitClass;
use TALLKit\TALLKitServiceProvider;

abstract class IconNamesTestCase extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), TALLKitServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('tallkit.icon.fetch', false);
    }
}

uses(IconNamesTestCase::class);

/**
 * MDI names tallkit doesn't ship and fetches on first use: without the network, the test can't check them.
 */
const FETCHED_MDI_ICONS = ['download', 'upload', 'filter-outline', 'filter-off-outline', 'view-column'];

beforeEach(function () {
    // tallkit keeps the icons it resolves (and their manifest) under storage/app/tallkit: pointed at the fake local
    // disk, so nothing is left in testbench's real storage, and its manifest read from there, not from a cache of
    // another storage path.
    $this->app->useStoragePath(Storage::disk('local')->path('storage'));
    iconNamesResetTallKitIconManifest();
});

afterEach(function () {
    iconNamesResetTallKitIconManifest();

});

test('every icon name resolves or is a known mdi icon', function () {
    $names = array_unique([...viewIconNames(), ...classIconNames()]);
    $lookup = TALLKit::iconLookup($names, fetch: false);

    foreach ($names as $name) {
        expect($lookup[$name]['status'] === 'found' || in_array($name, FETCHED_MDI_ICONS, true))->toBeTrue("The icon [{$name}] is neither shipped by tallkit nor a known MDI icon.");
    }
});

test('the icon names are found in the views', function () {
    expect(viewIconNames())->toEqualCanonicalizing(['filter-outline', 'filter-off-outline', 'download', 'upload', 'view-column', 'refresh']);
});

/**
 * Literal names: an icon="..." attribute, and the quoted names in a <tk:icon>'s name.
 *
 * @return array<int, string>
 */
function viewIconNames(): array
{
    $names = [];

    foreach (Finder::create()->files()->in(__DIR__.'/../../resources/views')->name('*.blade.php') as $file) {
        $contents = $file->getContents();

        preg_match_all('/(?<![\w:-])icon="([a-z0-9:-]+)"/', $contents, $matches);
        array_push($names, ...$matches[1]);

        preg_match_all('/<tk:icon\b.*?(?<![\w-])name="(.*?)"/s', $contents, $matches);

        foreach ($matches[1] as $name) {
            // A bound name keeps the literal names it picks between ($open ? 'lock-open' : 'lock').
            preg_match_all("/'([a-z0-9:-]+)'/", $name, $quoted);
            array_push($names, ...(preg_match('/^[a-z0-9:-]+$/', $name) ? [$name] : $quoted[1]));
        }
    }

    return array_values(array_unique($names));
}

/**
 * @return array<int, string>
 */
function classIconNames(): array
{
    // Every kind tallkit gives a file an icon for.
    $extensions = ['png', 'mp4', 'mp3', 'pdf', 'docx', 'xlsx', 'pptx', 'zip', 'txt', 'csv', 'json'];
    $file = FileColumn::make('file');
    $boolean = BooleanColumn::make('active');

    return [
        Action::show()->getIcon(),
        Action::edit()->getIcon(),
        Action::delete()->getIcon(),
        BulkAction::delete()->getIcon(),
        $boolean->getIcon(true),
        $boolean->getIcon(false),
        $boolean->getIcon(null),
        $file->getIcon('unknown'),
        ...array_map(fn (string $extension) => $file->getIcon("file.{$extension}"), $extensions),
    ];
}

/**
 * tallkit caches its icon manifest for the whole process, read from the storage path of the time.
 */
function iconNamesResetTallKitIconManifest(): void
{
    (new ReflectionProperty(TALLKitClass::class, 'iconManifest'))->setValue(null, null);
}
