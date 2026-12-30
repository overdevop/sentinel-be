<?php

declare(strict_types=1);

namespace Tests\Support;

use PhpToken;
use Symfony\Component\Finder\Finder;

/** Detecta código que omite el filtro por organización. */
final class ScopeBypass
{
    private const array METHODS = [
        'withoutglobalscope', 'withoutglobalscopes', 'withoutglobalscopesexcept',
        // newModelQuery() no está: ya incluye el filtro.
        'newquerywithoutscope', 'newquerywithoutscopes', 'newquerywithoutrelationships',
        'withoutevents', 'savequietly', 'createquietly', 'updatequietly', 'deletequietly', 'forcecreatequietly',
    ];

    /** @return list<string> */
    public static function in(string $path): array
    {
        $found = [];

        foreach (Finder::create()->files()->name('*.php')->in($path)->sortByName() as $file) {
            foreach (self::methods($file->getContents()) as $method) {
                $found[] = "{$file->getRelativePathname()} usa {$method}";
            }
        }

        return $found;
    }

    /** @return list<string> */
    public static function methods(string $code): array
    {
        $names = array_filter(
            PhpToken::tokenize($code),
            fn (PhpToken $token): bool => $token->is(T_STRING) && in_array(strtolower($token->text), self::METHODS, true),
        );

        return array_values(array_map(fn (PhpToken $token): string => $token->text, $names));
    }
}
