<?php

declare(strict_types=1);

namespace Tests\Unit;

use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

class ArchitectureTest extends TestCase
{
    private const WIRING = ['Console/Commands/HotelDemo.php', 'Providers/AppServiceProvider.php'];

    public function test_reservations_uses_only_the_public_contracts_of_other_modules(): void
    {
        $this->assertModulesDoNotUse(['Reservations'], [
            'App\Modules\Rooms\Internal\\',
            'App\Modules\Payments\Internal\\',
            'App\Modules\Notifications\Internal\\',
        ]);
    }

    public function test_rooms_does_not_depend_on_any_other_module(): void
    {
        $this->assertModulesDoNotUse(['Rooms'], [
            'App\Modules\Reservations\\',
            'App\Modules\Payments\\',
            'App\Modules\Notifications\\',
        ]);
    }

    public function test_payments_and_notifications_do_not_depend_on_reservations(): void
    {
        $this->assertModulesDoNotUse(['Payments', 'Notifications'], [
            'App\Modules\Reservations\\',
        ]);
    }

    public function test_only_a_module_and_the_wiring_use_its_internal_code(): void
    {
        $broken = [];

        foreach (array_diff($this->phpFilesIn(''), self::WIRING) as $file) {
            foreach ($this->namesUsedIn($file) as $name) {
                if (preg_match('/^App\\\\Modules\\\\(\w+)\\\\Internal\\\\/', $name, $owner)
                    && ! str_starts_with($file, "Modules/{$owner[1]}/")) {
                    $broken[] = "app/$file uses $name";
                }
            }
        }

        $this->assertSame([], $broken, implode(PHP_EOL, $broken));
    }

    private function assertModulesDoNotUse(array $modules, array $forbidden): void
    {
        $broken = [];

        foreach ($modules as $module) {
            $files = $this->phpFilesIn("Modules/$module");

            $this->assertNotEmpty($files, "No code found for the module $module.");

            foreach ($files as $file) {
                foreach ($this->namesUsedIn($file) as $name) {
                    foreach ($forbidden as $prefix) {
                        if (str_starts_with($name, $prefix)) {
                            $broken[] = "app/$file uses $name";
                        }
                    }
                }
            }
        }

        $this->assertSame([], $broken, implode(PHP_EOL, $broken));
    }

    private function phpFilesIn(string $folder): array
    {
        $files = [];

        foreach (Finder::create()->files()->name('*.php')->in($this->appPath($folder))->sortByName() as $file) {
            $files[] = ltrim($folder.'/'.$file->getRelativePathname(), '/');
        }

        return $files;
    }

    private function namesUsedIn(string $file): array
    {
        $code = (new ParserFactory)->createForHostVersion()->parse(file_get_contents($this->appPath($file)));
        $nodes = (new NodeTraverser(new NameResolver))->traverse($code);
        $finder = new NodeFinder;
        $names = [];

        foreach ($finder->findInstanceOf($nodes, Use_::class) as $use) {
            foreach ($use->uses as $item) {
                $names[] = $item->name->toString();
            }
        }

        foreach ($finder->findInstanceOf($nodes, GroupUse::class) as $group) {
            foreach ($group->uses as $item) {
                $names[] = $group->prefix->toString().'\\'.$item->name->toString();
            }
        }

        foreach ($finder->findInstanceOf($nodes, FullyQualified::class) as $name) {
            $names[] = $name->toString();
        }

        return array_values(array_unique($names));
    }

    private function appPath(string $path): string
    {
        return dirname(__DIR__, 2).'/app/'.$path;
    }
}
