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

        foreach (self::namesIn($code) as $name) {
            $parts = explode('\\', $name);

            if (array_slice($parts, 0, 2) !== ['App', 'Modules'] || ! isset($parts[2]) || $parts[2] === $module) {
                continue;
            }

            if (($parts[3] ?? null) !== 'Contracts') {
                $found[] = $name;
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * Nombres calificados del código, con los imports agrupados ya resueltos.
     *
     * @return list<string>
     */
    private static function namesIn(string $code): array
    {
        $tokens = array_values(array_filter(
            \PhpToken::tokenize($code),
            fn (\PhpToken $token): bool => ! $token->isIgnorable(),
        ));

        $names = [];
        $group = null;

        foreach ($tokens as $i => $token) {
            if ($token->is('}')) {
                $group = null;
            }

            $isName = $token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]);

            if ($group !== null) {
                if (($isName || $token->is(T_STRING)) && ! $tokens[$i - 1]->is(T_AS)) {
                    $names[] = $group.'\\'.$token->text;
                }

                continue;
            }

            if (! $isName) {
                continue;
            }

            $name = ltrim($token->text, '\\');

            if (($tokens[$i + 1] ?? null)?->is(T_NS_SEPARATOR) && ($tokens[$i + 2] ?? null)?->is('{')) {
                $group = $name;
            } else {
                $names[] = $name;
            }
        }

        return $names;
    }
}
