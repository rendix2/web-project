<?php declare(strict_types=1);

namespace Rendix2\Sniffs\Formatting;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

/**
 * An arrow function (`fn () => ...`) stays on ONE line (decided by the user 2026-12-18). What does not fit on a line is a closure with a
 * body: `function (X $x) : string { return ...; }` (`$this` is bound, other variables go to `use`). A body of an arrow function split over
 * lines is hard to read and breaks the chains inside it.
 */
final class ArrowFunctionOnOneLineSniff implements Sniff
{
    public function register() : array
    {
        return [T_FN];
    }

    public function process(File $phpcsFile, $stackPtr) : void
    {
        $tokens = $phpcsFile->getTokens();
        $closer = $tokens[$stackPtr]['scope_closer'] ?? null;

        if ($closer === null) {
            return;
        }

        // the closer is the token AFTER the body for a delimiter (`)`, `,`, `;`), which can stand on the next line
        $delimiters = [T_COMMA, T_SEMICOLON, T_CLOSE_PARENTHESIS, T_CLOSE_SQUARE_BRACKET, T_CLOSE_SHORT_ARRAY];
        $from = in_array($tokens[$closer]['code'], $delimiters, true) ? $closer - 1 : $closer;
        $end = $phpcsFile->findPrevious(Tokens::$emptyTokens, $from, null, true);

        if ($end === false || $tokens[$end]['line'] === $tokens[$stackPtr]['line']) {
            return;
        }

        $phpcsFile->addError('An arrow function stays on one line: write a closure with a body (function () { return ...; }).', $stackPtr, 'OverSeveralLines');
    }
}
