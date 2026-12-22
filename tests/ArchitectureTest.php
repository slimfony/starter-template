<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The code rules of slimfony/core (its GUIDELINES.md), checked for this service's own code.
 */
final class ArchitectureTest extends TestCase
{
    private const string ROOT = __DIR__ . '/..';

    /**
     * @return iterable<string, array{string, string}> directory, namespace
     */
    public static function codeBases(): iterable
    {
        yield 'src' => [self::ROOT . '/src', 'App\\'];
        yield 'tests' => [self::ROOT . '/tests', 'App\\Tests\\'];
    }

    /**
     * @return array<string, class-string> file => class name
     */
    private static function classesIn(string $directory, string $namespace): array
    {
        $classes = [];
        $root = (string) realpath($directory);
        foreach (self::phpFilesIn($root) as $file) {
            $name = $namespace . str_replace('/', '\\', str_replace('\\', '/', substr($file, \strlen($root) + 1, -4)));
            self::assertTrue(class_exists($name) || interface_exists($name) || enum_exists($name), $name . ' does not match its file name (PSR-4)');
            $classes[$file] = $name;
        }
        self::assertNotSame([], $classes);

        return $classes;
    }

    /**
     * @return list<string>
     */
    private static function phpFilesIn(string $directory): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && 'php' === $file->getExtension()) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    public function testEveryFileDeclaresStrictTypes(): void
    {
        foreach (['src', 'tests', 'config', 'public', 'scripts'] as $directory) {
            if (!is_dir(self::ROOT . '/' . $directory)) {
                continue; // scripts/ is gone once the rename script deleted itself
            }
            foreach (self::phpFilesIn(self::ROOT . '/' . $directory) as $file) {
                self::assertMatchesRegularExpression('/^<\?php\s+declare\(strict_types=1\);/', (string) file_get_contents($file), $file);
            }
        }
    }

    #[DataProvider('codeBases')]
    public function testEveryClassIsFinalOrAbstract(string $directory, string $namespace): void
    {
        foreach (self::classesIn($directory, $namespace) as $name) {
            $class = new \ReflectionClass($name);
            if ($class->isInterface() || $class->isEnum()) {
                continue;
            }
            self::assertTrue($class->isFinal() || $class->isAbstract(), $name . ' must be final (or abstract): composition over inheritance');
        }
    }

    #[DataProvider('codeBases')]
    public function testEveryClassConstantHasANativeType(string $directory, string $namespace): void
    {
        foreach (self::classesIn($directory, $namespace) as $name) {
            foreach (new \ReflectionClass($name)->getReflectionConstants() as $constant) {
                if ($constant->getDeclaringClass()->getName() === $name && !$constant->isEnumCase()) {
                    self::assertTrue($constant->hasType(), \sprintf('%s::%s needs a native type', $name, $constant->getName()));
                }
            }
        }
    }

    #[DataProvider('codeBases')]
    public function testEveryMethodThatImplementsOrOverridesIsMarkedWithOverride(string $directory, string $namespace): void
    {
        foreach (self::classesIn($directory, $namespace) as $name) {
            $class = new \ReflectionClass($name);
            foreach ($class->getMethods() as $method) {
                if ($method->getDeclaringClass()->getName() !== $name || $method->isConstructor() || $method->isPrivate() || ($class->isEnum() && \in_array($method->getName(), ['cases', 'from', 'tryFrom'], true))) {
                    continue;
                }
                $parent = $class->getParentClass();
                $inherited = (false !== $parent && $parent->hasMethod($method->getName()))
                    || [] !== array_filter($class->getInterfaces(), static fn(\ReflectionClass $i): bool => $i->hasMethod($method->getName()));
                if ($inherited) {
                    self::assertNotSame([], $method->getAttributes(\Override::class), \sprintf('%s::%s() needs #[\Override]', $name, $method->getName()));
                }
            }
        }
    }

    #[DataProvider('codeBases')]
    public function testAClassWhoseEveryPropertyIsReadonlyIsAReadonlyClass(string $directory, string $namespace): void
    {
        $offenders = [];
        foreach (self::classesIn($directory, $namespace) as $name) {
            $class = new \ReflectionClass($name);
            if ($class->isInterface() || $class->isEnum() || $class->isReadOnly() || false !== $class->getParentClass()) { // a readonly class cannot extend one that is not
                continue;
            }
            $properties = $class->getProperties();
            if ([] !== $properties && array_all($properties, static fn(\ReflectionProperty $property): bool => $property->isReadOnly())) {
                $offenders[] = $name;
            }
        }
        self::assertSame([], $offenders, 'every property of these classes is readonly: declare the class readonly');
    }

    #[DataProvider('codeBases')]
    public function testNoErrorIsSuppressedWithTheAtOperator(string $directory, string $namespace): void
    {
        foreach (array_keys(self::classesIn($directory, $namespace)) as $file) {
            $suppressions = \count(array_filter(\PhpToken::tokenize((string) file_get_contents($file)), static fn(\PhpToken $token): bool => $token->is('@')));
            self::assertSame(0, $suppressions, $file . ': no @ suppression; check before the call or use the stream error_mode');
        }
    }

    #[DataProvider('codeBases')]
    public function testNoParameterIsImplicitlyNullable(string $directory, string $namespace): void
    {
        foreach (self::classesIn($directory, $namespace) as $name) {
            foreach (new \ReflectionClass($name)->getMethods() as $method) {
                foreach ($method->getParameters() as $parameter) {
                    $type = $parameter->getType();
                    $nullDefault = $parameter->isDefaultValueAvailable() && null === $parameter->getDefaultValue();
                    self::assertFalse($nullDefault && null !== $type && !$type->allowsNull(), \sprintf('%s::%s(): $%s defaults to null, so its type must say ?', $name, $method->getName(), $parameter->getName()));
                }
            }
        }
    }
}
