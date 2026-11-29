<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Services\AuthService;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\DiscountConfigService;
use App\Services\OfferService;
use App\Services\OrderReadService;
use App\Services\OrderService;
use App\Services\PricingService;
use App\Services\VendorNotificationService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Enforces the forbidden edges in .claude/context/dependency-map.md §11 and the service graph in §1.
 * Pure file and reflection checks: no app boot, no database.
 */
final class LayerRulesTest extends TestCase
{
    /** The service graph (map §1): each service may inject only these services. */
    private const array SERVICE_GRAPH = [
        OfferService::class => [],
        CatalogService::class => [OfferService::class],
        CustomerService::class => [],
        DiscountConfigService::class => [],
        PricingService::class => [OfferService::class, CustomerService::class, DiscountConfigService::class],
        OrderReadService::class => [],
        OrderService::class => [PricingService::class, OrderReadService::class],
        VendorNotificationService::class => [OrderService::class],
        AuthService::class => [CustomerService::class],
    ];

    private const string MODELS = 'App\\Models\\';
    private const string SERVICES = 'App\\Services\\';
    private const string DB = 'Illuminate\\Support\\Facades\\DB';
    private const string CACHE = 'Illuminate\\Support\\Facades\\Cache';

    /** @return array<string, array{string, list<string>, list<string>}> layer dir, forbidden import prefixes, forbidden code patterns */
    public static function forbiddenEdges(): array
    {
        $pure = [self::MODELS, self::SERVICES, 'Illuminate\\Support\\Facades\\', 'Illuminate\\Database\\'];
        $pureCalls = ['/\bconfig\(/', '/\bcache\(/', '/\bapp\(/', '/\\\\?\b(DB|Cache)::/'];

        return [
            'controllers' => ['Http/Controllers', [self::MODELS, self::DB, self::CACHE], ['/\\\\?\b(DB|Cache)::/']],
            'middleware' => ['Http/Middleware', [self::MODELS, self::DB, self::SERVICES], ['/\\\\?\bDB::/']],
            'requests' => ['Http/Requests', [self::MODELS, self::DB, self::CACHE, self::SERVICES], ['/\\\\?\b(DB|Cache)::/']],
            'resources' => ['Http/Resources', [self::MODELS, self::DB, self::CACHE, self::SERVICES, 'App\\Helpers\\'], ['/\bconfig\(/', '/\\\\?\b(DB|Cache)::/']],
            'helpers' => ['Helpers', $pure, $pureCalls],
            'discount rules' => ['Discounts', $pure, $pureCalls],
            'pricing strategies' => ['Pricing', $pure, $pureCalls],
            'dtos' => ['Data', [self::MODELS, 'Illuminate\\Database\\', self::SERVICES], []],
            'jobs' => ['Jobs', [self::MODELS, self::DB], ['/\\\\?\bDB::/']],
            'commands' => ['Console/Commands', [self::MODELS, self::DB], ['/\\\\?\bDB::/']],
            'models' => ['Models', [self::SERVICES, self::DB], ['/\\\\?\bDB::/']],
        ];
    }

    /**
     * @param list<string> $forbiddenImports
     * @param list<string> $forbiddenPatterns
     */
    #[DataProvider('forbiddenEdges')]
    public function test_layer_does_not_reach_forbidden_layers(string $dir, array $forbiddenImports, array $forbiddenPatterns): void
    {
        $violations = [];
        foreach (self::phpFiles($dir) as $file) {
            $code = self::withoutComments((string) file_get_contents($file));
            foreach (self::imports($code) as $import) {
                foreach ($forbiddenImports as $prefix) {
                    if ($import === $prefix || str_starts_with($import, $prefix)) {
                        $violations[] = self::relative($file) . " imports {$import}";
                    }
                }
            }
            foreach ($forbiddenPatterns as $pattern) {
                if (preg_match($pattern, self::afterImports($code), $m) === 1) {
                    $violations[] = self::relative($file) . " uses {$m[0]}";
                }
            }
        }

        $this->assertSame([], $violations);
    }

    /** @return array<string, array{string}> */
    public static function singleServiceEntryPoints(): array
    {
        return ['controllers' => ['Http/Controllers'], 'jobs' => ['Jobs'], 'commands' => ['Console/Commands']];
    }

    #[DataProvider('singleServiceEntryPoints')]
    public function test_entry_point_depends_on_at_most_one_service(string $dir): void
    {
        $violations = [];
        foreach (self::phpFiles($dir) as $file) {
            $services = array_filter(
                self::imports(self::withoutComments((string) file_get_contents($file))),
                static fn(string $import): bool => str_starts_with($import, self::SERVICES),
            );
            if (count($services) > 1) {
                $violations[] = self::relative($file) . ' uses ' . implode(', ', $services);
            }
        }

        $this->assertSame([], $violations);
    }

    public function test_every_service_is_in_the_map(): void
    {
        $found = array_map(
            static fn(string $file): string => self::SERVICES . basename($file, '.php'),
            self::phpFiles('Services'),
        );
        sort($found);
        $mapped = array_keys(self::SERVICE_GRAPH);
        sort($mapped);

        $this->assertSame($mapped, $found, 'A new service needs a row in dependency-map.md §1–2 and in SERVICE_GRAPH.');
    }

    public function test_services_inject_only_the_services_below_them(): void
    {
        $violations = [];
        foreach (self::SERVICE_GRAPH as $service => $allowed) {
            foreach ((new ReflectionClass($service))->getConstructor()?->getParameters() ?? [] as $parameter) {
                $type = $parameter->getType();
                if ($type instanceof ReflectionNamedType && str_starts_with($type->getName(), self::SERVICES)
                    && ! in_array($type->getName(), $allowed, true)) {
                    $violations[] = "{$service} injects {$type->getName()}";
                }
            }
        }

        $this->assertSame([], $violations);
    }

    public function test_only_services_and_providers_import_the_db_facade_or_models(): void
    {
        $violations = [];
        foreach (self::phpFiles('') as $file) {
            $relative = self::relative($file);
            if (preg_match('#^app/(Services|Providers|Models)/#', $relative) === 1) {
                continue;
            }
            foreach (self::imports(self::withoutComments((string) file_get_contents($file))) as $import) {
                if ($import === self::DB || str_starts_with($import, self::MODELS)) {
                    $violations[] = "{$relative} imports {$import}";
                }
            }
        }

        $this->assertSame([], $violations);
    }

    public function test_every_app_file_declares_strict_types(): void
    {
        $missing = array_values(array_filter(
            array_map(self::relative(...), self::phpFiles('')),
            static fn(string $file): bool => ! str_contains((string) file_get_contents(self::root() . '/' . $file), 'declare(strict_types=1);'),
        ));

        $this->assertSame([], $missing);
    }

    /** Guards against a vacuous pass: the scanner must actually see the layers it checks. */
    public function test_the_scanner_finds_every_populated_layer(): void
    {
        foreach (['Http/Controllers', 'Http/Middleware', 'Http/Requests', 'Http/Resources', 'Helpers', 'Discounts', 'Pricing', 'Data', 'Jobs', 'Console/Commands', 'Services'] as $dir) {
            $this->assertNotEmpty(self::phpFiles($dir), "No PHP files found in app/{$dir}");
        }
        $this->assertContains('App\\Services\\CatalogService', self::imports((string) file_get_contents(self::root() . '/app/Http/Controllers/Api/ProductController.php')));
    }

    /** @return list<string> absolute paths */
    private static function phpFiles(string $dir): array
    {
        $path = self::root() . '/app' . ($dir === '' ? '' : '/' . $dir);
        if (! is_dir($path)) {
            return [];
        }
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    /** @return list<string> fully qualified names from top-level `use` statements */
    private static function imports(string $code): array
    {
        preg_match_all('/^use\s+(?:function\s+|const\s+)?([^;\s]+)(?:\s+as\s+\w+)?;/m', $code, $matches);

        return $matches[1];
    }

    private static function afterImports(string $code): string
    {
        return (string) preg_replace('/^use\s+[^;]+;/m', '', $code);
    }

    private static function withoutComments(string $code): string
    {
        $stripped = '';
        foreach (token_get_all($code) as $token) {
            $stripped .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token;
        }

        return $stripped;
    }

    private static function relative(string $file): string
    {
        return ltrim(substr($file, strlen(self::root())), '/');
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
