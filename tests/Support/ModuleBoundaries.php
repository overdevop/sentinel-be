<?php

declare(strict_types=1);

namespace Tests\Support;

use Symfony\Component\Finder\Finder;

/** Detecta usos de clases internas de un módulo desde otro. */
final class ModuleBoundaries
{
    /** @return list<string> */
    public static function violationsIn(string $modulesPath): array
    {
        $violations = [];

        foreach (Finder::create()->files()->name('*.php')->in($modulesPath)->sortByName() as $file) {
            $module = explode('/', str_replace('\\', '/', $file->getRelativePathname()))[0];

            foreach (self::violations($module, $file->getContents()) as $class) {
                $violations[] = "{$file->getRelativePathname()} usa {$class}";
            }
        }

        return $violations;
    }

    /** @return list<string> */
    public static function violations(string $module, string $code): array
    {
        $found = [];

        foreach (\PhpToken::tokenize($code) as $token) {
            if (! $token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                continue;
            }

            $parts = explode('\\', ltrim($token->text, '\\'));

            if (array_slice($parts, 0, 2) !== ['App', 'Modules'] || ! isset($parts[2]) || $parts[2] === $module) {
                continue;
            }

            if (($parts[3] ?? null) !== 'Contracts') {
                $found[] = implode('\\', $parts);
            }
        }

        return array_values(array_unique($found));
    }
}
