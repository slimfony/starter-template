<?php

declare(strict_types=1);

// Gives this service your namespace and your package name:
//
//   php scripts/rename.php "Acme\Orders" acme/orders [--delete-self]
//
// It reads the current names from composer.json, so running it again with the same names changes nothing, and changes
// - the PHP namespace in src/, tests/, config/, public/ and the README samples, and the autoload maps in composer.json,
// - the package name in composer.json and the README title,
// - the compose project and image name in compose.yaml and the image title in the Dockerfile,
// then updates the lock file's hash and regenerates the autoloader. --delete-self removes this script afterwards.

$arguments = $_SERVER['argv'] ?? null;
$arguments = is_array($arguments) ? array_values(array_filter($arguments, is_string(...))) : [];
$deleteSelf = in_array('--delete-self', $arguments, true);
$arguments = array_values(array_diff($arguments, ['--delete-self']));
if (PHP_SAPI !== 'cli' || 3 !== count($arguments)) {
    fwrite(STDERR, "Usage: php scripts/rename.php \"Vendor\\Namespace\" vendor/package [--delete-self]\n");
    exit(1);
}

[, $namespace, $package] = $arguments;
$segment = '[A-Z][A-Za-z0-9]*';
if (1 !== preg_match("/^{$segment}(\\\\{$segment})*$/D", $namespace) || 1 !== preg_match('#^[a-z0-9]+([_.-][a-z0-9]+)*/[a-z0-9]+([_.-][a-z0-9]+)*$#D', $package)) {
    fwrite(STDERR, "The namespace looks like Acme\\Orders, the package like acme/orders (lower case, digits, - _ .).\n");
    exit(1);
}
$reserved = ['Abstract', 'And', 'Array', 'As', 'Break', 'Callable', 'Case', 'Catch', 'Class', 'Clone', 'Const', 'Continue', 'Declare', 'Default', 'Do', 'Echo', 'Else', 'Elseif', 'Empty', 'Enum', 'Eval', 'Exit', 'Extends', 'Final', 'Finally', 'Fn', 'For', 'Foreach', 'Function', 'Global', 'Goto', 'If', 'Implements', 'Include', 'Instanceof', 'Insteadof', 'Interface', 'Isset', 'List', 'Match', 'Namespace', 'New', 'Or', 'Print', 'Private', 'Protected', 'Public', 'Readonly', 'Require', 'Return', 'Static', 'Switch', 'Throw', 'Trait', 'Try', 'Unset', 'Use', 'Var', 'While', 'Xor', 'Yield'];
if ([] !== array_intersect(array_map(ucfirst(...), array_map(strtolower(...), explode('\\', $namespace))), $reserved)) {
    fwrite(STDERR, "A part of the namespace is a PHP keyword.\n");
    exit(1);
}

$root = dirname(__DIR__);
$read = static function (string $file) use ($root): string {
    $content = file_get_contents("$root/$file");
    if (false === $content) {
        fwrite(STDERR, "Cannot read $file.\n");
        exit(1);
    }

    return $content;
};
$write = static function (string $file, string $content) use ($root, $read): bool {
    if ($read($file) === $content) {
        return false;
    }
    if (false === file_put_contents("$root/$file", $content)) {
        fwrite(STDERR, "Cannot write $file.\n");
        exit(1);
    }

    return true;
};

// the current names, from composer.json
$composer = json_decode($read('composer.json'), true, 16, JSON_THROW_ON_ERROR);
$oldPackage = is_array($composer) && is_string($composer['name'] ?? null) ? $composer['name'] : '';
$autoload = is_array($composer) && is_array($composer['autoload'] ?? null) && is_array($composer['autoload']['psr-4'] ?? null) ? $composer['autoload']['psr-4'] : [];
$oldNamespace = rtrim((string) array_search('src/', $autoload, true), '\\');
if ('' === $oldPackage || '' === $oldNamespace) {
    fwrite(STDERR, "composer.json has no package name or no PSR-4 namespace for src/.\n");
    exit(1);
}

// the namespace: wherever it starts a qualified name (`App\`, `\App\`), never inside another name; JSON escapes backslashes
$rename = static function (string $text, string $old, string $new): string {
    return preg_replace_callback('/(?<![A-Za-z0-9_])' . preg_quote($old, '/') . '(?=\\\\)/', static fn(): string => $new, $text) ?? $text;
};
$json = static fn(string $name): string => str_replace('\\', '\\\\', $name);
$changed = (int) $write('composer.json', $rename($read('composer.json'), $json($oldNamespace), $json($namespace)));
$files = ['README.md', 'phpstan.neon.dist', '.php-cs-fixer.dist.php', 'phpunit.xml.dist'];
foreach (['src', 'tests', 'config', 'public'] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$folder", FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file instanceof SplFileInfo && 'php' === $file->getExtension()) {
            $files[] = $folder . substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', "$root/$folder")));
        }
    }
}
foreach ($files as $file) {
    $changed += (int) $write($file, $rename($read($file), $oldNamespace, $namespace));
}

// the package name and the names derived from it (the compose project is the part after the slash)
$oldProject = substr($oldPackage, (int) strrpos($oldPackage, '/') + 1);
$project = substr($package, (int) strrpos($package, '/') + 1);
$changed += (int) $write('composer.json', preg_replace('/"name":\s*"[^"]*"/', '"name": "' . $package . '"', $read('composer.json'), 1) ?? $read('composer.json'));
$changed += (int) $write('README.md', preg_replace('/^# .*$/m', '# ' . $package, $read('README.md'), 1) ?? $read('README.md'));
$changed += (int) $write('compose.yaml', str_replace(['name: ' . $oldProject . "\n", 'image: ' . $oldPackage . ':'], ['name: ' . $project . "\n", 'image: ' . $package . ':'], $read('compose.yaml')));
$changed += (int) $write('Dockerfile', str_replace('org.opencontainers.image.title="' . $oldPackage . '"', 'org.opencontainers.image.title="' . $package . '"', $read('Dockerfile')));

if ($deleteSelf) {
    $changed += (int) $write('phpstan.neon.dist', str_replace(', scripts]', ']', $read('phpstan.neon.dist')));
    unlink(__FILE__);
    $left = scandir(__DIR__);
    if (false !== $left && [] === array_diff($left, ['.', '..'])) {
        rmdir(__DIR__);
    }
}

echo "$changed changes: namespace $namespace, package $package.\n";

// composer.lock carries a hash of composer.json (the name is part of it); the autoloader knows the namespace
$composerBinary = getenv('COMPOSER_BINARY');
$composerCommand = is_string($composerBinary) && '' !== $composerBinary ? escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($composerBinary) : 'composer';
chdir($root);
foreach (['update --lock --no-install --no-interaction --quiet --ignore-platform-reqs', 'dump-autoload --no-interaction'] as $command) {
    passthru("$composerCommand $command", $status);
    if (0 !== $status) {
        fwrite(STDERR, "`composer $command` failed: run it yourself.\n");
        exit(1);
    }
}
echo "Done. Run: composer ci\n";
