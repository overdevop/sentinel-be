<?php

declare(strict_types=1);

namespace Tests\Support;

use PhpToken;
use Symfony\Component\Finder\Finder;

/** Detecta código que omite el filtro por organización o que consulta con SQL directo, donde el filtro no actúa. */
final class ScopeBypass
{
    private const array METHODS = [
        'withoutglobalscope', 'withoutglobalscopes', 'withoutglobalscopesexcept',
        // OrganizationQuery ya impide ejecutarlas sin filtro. Aquí se avisa antes de llegar a ejecutarlas.
        'newquerywithoutscope', 'newquerywithoutscopes', 'newquerywithoutrelationships',
        'withoutevents', 'savequietly', 'createquietly', 'updatequietly', 'deletequietly', 'forcecreatequietly',
        'fromquery', 'getconnection', 'resolveconnection',
    ];

    /** Llamadas que, desde cualquier modelo, añaden otra tabla o SQL en texto. En un enum, usa tryFrom() en lugar de from(). */
    private const array OTHER_TABLES = [
        'join', 'joinwhere', 'joinsub', 'joinlateral', 'leftjoin', 'leftjoinwhere', 'leftjoinsub', 'leftjoinlateral',
        'rightjoin', 'rightjoinwhere', 'rightjoinsub', 'crossjoin', 'crossjoinsub', 'straightjoin', 'straightjoinwhere', 'straightjoinsub',
        'from', 'fromsub', 'fromraw', 'selectraw', 'selectexpression', 'whereraw', 'orwhereraw', 'havingraw', 'orhavingraw', 'orderbyraw', 'groupbyraw', 'rawvalue',
    ];

    /** De DB:: solo se admite lo que no consulta datos. */
    private const array SAFE_DB = ['transaction', 'aftercommit', 'prohibitdestructivecommands'];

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
        $tokens = array_values(array_filter(PhpToken::tokenize($code), fn (PhpToken $token): bool => ! $token->isIgnorable()));
        $found = [];

        foreach ($tokens as $index => $token) {
            $name = strtolower($token->text);
            $class = ($tokens[$index - 1] ?? null)?->is(T_DOUBLE_COLON) ? strtolower($tokens[$index - 2]->text ?? '') : '';

            if ($token->is(T_STRING) && in_array($name, self::METHODS, true)) {
                $found[] = $token->text;
            } elseif (($tokens[$index - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]) && ($tokens[$index + 1]->text ?? '') === '(' && in_array($name, self::OTHER_TABLES, true)) {
                $found[] = $token->text;
            } elseif (str_ends_with($class, 'db') && ! in_array($name, self::SAFE_DB, true) && ! $token->is(T_CLASS)) {
                $found[] = 'DB::'.$token->text;
            } elseif (str_ends_with($class, 'rule') && in_array($name, ['exists', 'unique'], true)) {
                $found[] = 'Rule::'.$token->text;
            } elseif ($token->is(T_CONSTANT_ENCAPSED_STRING) && preg_match('/\A[\'"](exists|unique):/i', $token->text, $match) === 1) {
                $found[] = "la regla {$match[1]}";
            }
        }

        return $found;
    }
}
