<?php declare(strict_types=1);

namespace Rendix2\Sniffs\Formatting;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

/**
 * A call with an argument over several lines (an array, a nested call, a closure) has EVERY argument on its own line, the ")" on its own line too (decided by
 * the user 2026-12-18; PSR2 lets the array stay on the line of the "(" and of the other arguments):
 *
 *     Html::el('i', [
 *         'class' => $icon,
 *     ])
 *
 *     Html::el(
 *         'i',
 *         [
 *             'class' => $icon,
 *         ],
 *     )
 *
 * phpcbf puts every argument on a new line, moves the lines of an array one level deeper and adds the trailing comma. A call of a
 * method or a function only (not a declaration); arguments of one line are left alone.
 */
final class MultiLineArgumentOnOwnLinesSniff implements Sniff
{
    public function register() : array
    {
        return [T_OPEN_PARENTHESIS];
    }

    public function process(File $phpcsFile, $stackPtr) : void
    {
        $tokens = $phpcsFile->getTokens();
        $closer = $tokens[$stackPtr]['parenthesis_closer'] ?? null;
        $before = $phpcsFile->findPrevious(Tokens::$emptyTokens, $stackPtr - 1, null, true);

        if ($closer === null || $before === false || $tokens[$before]['code'] !== T_STRING) {
            return;
        }

        $beforeName = $phpcsFile->findPrevious(Tokens::$emptyTokens, $before - 1, null, true);

        if ($beforeName !== false && in_array($tokens[$beforeName]['code'], [T_FUNCTION, T_CONST, T_CLASS, T_INTERFACE, T_ENUM, T_USE], true)) {
            return;
        }

        if ($tokens[$stackPtr]['line'] === $tokens[$closer]['line']) {
            return;
        }

        $arguments = $this->arguments($phpcsFile, $stackPtr, $closer);

        if ($arguments === [] || !$this->hasMultiLineArgument($tokens, $arguments)) {
            return;
        }

        $breaks = $this->breaksNeeded($tokens, $stackPtr, $closer, $arguments);

        if ($breaks === []) {
            return;
        }

        $fix = $phpcsFile->addFixableError(
            'A call with an argument over several lines has every argument on its own line.',
            $stackPtr,
            'ArgumentsShareALine',
        );

        if ($fix === true) {
            $this->fix($phpcsFile, $stackPtr, $closer, $arguments, $breaks);
        }
    }

    /**
     * @return list<array{int, int}> [first token, last token] of every argument
     */
    private function arguments(File $phpcsFile, int $opener, int $closer) : array
    {
        $tokens = $phpcsFile->getTokens();
        $arguments = [];
        $start = null;
        $last = null;

        for ($i = $opener + 1; $i < $closer; $i++) {
            $code = $tokens[$i]['code'];

            if (isset(Tokens::$commentTokens[$code])) {
                return [];
            }

            if ($code === T_COMMA) {
                if ($start !== null && $last !== null) {
                    $arguments[] = [$start, $last];
                }

                $start = null;
                $last = null;
                continue;
            }

            if ($code === T_WHITESPACE) {
                continue;
            }

            if ($start === null) {
                $start = $i;
            }

            $end = $i;

            if (isset($tokens[$i]['bracket_closer']) && $tokens[$i]['bracket_opener'] === $i) {
                $end = $tokens[$i]['bracket_closer'];
            } elseif (isset($tokens[$i]['parenthesis_closer']) && $tokens[$i]['parenthesis_opener'] === $i) {
                $end = $tokens[$i]['parenthesis_closer'];
            } elseif ($code === T_OPEN_CURLY_BRACKET && isset($tokens[$i]['scope_closer'])) {
                $end = $tokens[$i]['scope_closer'];
            }

            $i = $end;
            $last = $end;
        }

        if ($start !== null && $last !== null) {
            $arguments[] = [$start, $last];
        }

        return $arguments;
    }

    /**
     * An argument over several lines: an array, a nested call, a closure (`foo(function () {` too).
     *
     * @param array<int, array<string, mixed>> $tokens
     * @param list<array{int, int}> $arguments
     */
    private function hasMultiLineArgument(array $tokens, array $arguments) : bool
    {
        foreach ($arguments as [$first, $last]) {
            if ($tokens[$first]['line'] !== $tokens[$last]['line']) {
                return true;
            }
        }

        return false;
    }

    /**
     * The arguments (by index) that do not start a line of their own, and -1 for the ")" that does not.
     *
     * @param array<int, array<string, mixed>> $tokens
     * @param list<array{int, int}> $arguments
     *
     * @return list<int>
     */
    private function breaksNeeded(array $tokens, int $opener, int $closer, array $arguments) : array
    {
        $needed = [];
        $previousLine = $tokens[$opener]['line'];

        foreach ($arguments as $index => [$first, $last]) {
            if ($tokens[$first]['line'] === $previousLine) {
                $needed[] = $index;
            }

            $previousLine = $tokens[$last]['line'];
        }

        if ($tokens[$closer]['line'] === $previousLine) {
            $needed[] = -1;
        }

        return $needed;
    }

    /**
     * @param list<array{int, int}> $arguments
     * @param list<int> $breaks
     */
    private function fix(File $phpcsFile, int $opener, int $closer, array $arguments, array $breaks) : void
    {
        $tokens = $phpcsFile->getTokens();
        $eol = $phpcsFile->eolChar;
        $base = $this->indentOfLine($tokens, $tokens[$opener]['line']);
        $inner = $base . '    ';
        $phpcsFile->fixer->beginChangeset();
        $gapStart = $opener + 1;

        foreach ($arguments as $index => [$first, $last]) {
            if (in_array($index, $breaks, true)) {
                $this->setGap($phpcsFile, $gapStart, $first, $eol . $inner);

                // the lines of an argument that was pulled onto a new line follow it one level deeper
                for ($i = $first + 1; $i <= $last; $i++) {
                    if ($tokens[$i]['column'] !== 1 || $tokens[$i - 1]['line'] >= $tokens[$i]['line']) {
                        continue;
                    }

                    if ($tokens[$i]['code'] !== T_WHITESPACE) {
                        // a line that starts with a token, no indent (a "]" in the first column)
                        $phpcsFile->fixer->addContentBefore($i, '    ');
                    } elseif (trim((string) $tokens[$i]['content'], ' ') === '') {
                        $phpcsFile->fixer->replaceToken($i, '    ' . $tokens[$i]['content']);
                    }
                }
            }

            $comma = $phpcsFile->findNext(Tokens::$emptyTokens, $last + 1, $closer, true);
            $gapStart = $last + 1;

            if ($comma !== false && $tokens[$comma]['code'] === T_COMMA) {
                $gapStart = $comma + 1;
            }
        }

        // the last argument: a trailing comma, then ")" on its own line
        [, $lastToken] = $arguments[count($arguments) - 1];
        $afterLast = $phpcsFile->findNext(Tokens::$emptyTokens, $lastToken + 1, $closer, true);

        if ($afterLast === false) {
            $phpcsFile->fixer->addContent($lastToken, ',');
            $gapStart = $lastToken + 1;
        } else {
            $gapStart = $afterLast + 1;
        }

        $this->setGap($phpcsFile, $gapStart, $closer, $eol . $base);
        $phpcsFile->fixer->endChangeset();
    }

    private function setGap(File $phpcsFile, int $from, int $to, string $text) : void
    {
        if ($from >= $to) {
            $phpcsFile->fixer->addContentBefore($to, $text);

            return;
        }

        $phpcsFile->fixer->replaceToken($from, $text);

        for ($i = $from + 1; $i < $to; $i++) {
            $phpcsFile->fixer->replaceToken($i, '');
        }
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     */
    private function indentOfLine(array $tokens, int $line) : string
    {
        foreach ($tokens as $token) {
            if ($token['line'] === $line) {
                return $token['code'] === T_WHITESPACE ? rtrim((string) $token['content'], "\r\n") : '';
            }
        }

        return '';
    }
}
