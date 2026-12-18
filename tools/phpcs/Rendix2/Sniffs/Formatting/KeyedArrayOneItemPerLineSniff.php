<?php declare(strict_types=1);

namespace Rendix2\Sniffs\Formatting;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

/**
 * An array with keys (`key => value`) and at least two items has every item on its own line (decided by the user 2026-12-18):
 *
 *     ['user' => $id, 'token' => $hash]
 *
 *     [
 *         'user' => $id,
 *         'token' => $hash,
 *     ]
 *
 * A list without keys (`['a', 'b']`) and an array of one item stay as they are. phpcbf fixes an array that is written on ONE line (nested
 * keyed arrays are fixed by the next pass, as they then stand on their own line); an array that is already on several lines is only reported.
 */
final class KeyedArrayOneItemPerLineSniff implements Sniff
{
    public function register() : array
    {
        return [T_OPEN_SHORT_ARRAY];
    }

    public function process(File $phpcsFile, $stackPtr) : void
    {
        $tokens = $phpcsFile->getTokens();
        $closer = $tokens[$stackPtr]['bracket_closer'];
        $commas = [];
        $arrows = 0;
        $items = 0;
        $itemOpen = false;

        for ($i = $stackPtr + 1; $i < $closer; $i++) {
            $code = $tokens[$i]['code'];

            if (isset(Tokens::$commentTokens[$code])) {
                return;
            }

            if (isset($tokens[$i]['bracket_closer']) && $tokens[$i]['bracket_opener'] === $i) {
                $i = $tokens[$i]['bracket_closer'];
                $itemOpen = true;
                continue;
            }

            if (isset($tokens[$i]['parenthesis_closer']) && $tokens[$i]['parenthesis_opener'] === $i) {
                $i = $tokens[$i]['parenthesis_closer'];
                $itemOpen = true;
                continue;
            }

            if (isset($tokens[$i]['scope_closer']) && $tokens[$i]['scope_opener'] === $i) {
                $i = $tokens[$i]['scope_closer'];
                $itemOpen = true;
                continue;
            }

            if ($code === T_COMMA) {
                $commas[] = $i;
                $items++;
                $itemOpen = false;
            } elseif ($code === T_DOUBLE_ARROW) {
                $arrows++;
                $itemOpen = true;
            } elseif ($code !== T_WHITESPACE) {
                $itemOpen = true;
            }
        }

        if ($itemOpen) {
            $items++;
        }

        $multiLine = $tokens[$stackPtr]['line'] !== $tokens[$closer]['line'];

        if ($multiLine) {
            $this->checkIndent($phpcsFile, $stackPtr, $closer, $commas);
        }

        if ($arrows === 0 || $items < 2) {
            return;
        }

        if ($multiLine) {
            $this->reportOnSharedLine($phpcsFile, $stackPtr, $closer, $commas);

            return;
        }

        $fix = $phpcsFile->addFixableError('Every item of an array with keys belongs on its own line.', $stackPtr, 'KeyedArrayOnOneLine');

        if ($fix === true) {
            $this->fix($phpcsFile, $stackPtr, $closer, $commas);
        }
    }

    /**
     * The items of an array over several lines stand one level (4 spaces) deeper than the line of its "[", the "]" under that line.
     *
     * @param list<int> $commas
     */
    private function checkIndent(File $phpcsFile, int $opener, int $closer, array $commas) : void
    {
        $tokens = $phpcsFile->getTokens();
        $base = $this->indentOfLine($tokens, $tokens[$opener]['line']);
        $starts = [];
        $first = $phpcsFile->findNext(Tokens::$emptyTokens, $opener + 1, $closer, true);

        if ($first !== false) {
            $starts[] = $first;
        }

        foreach ($commas as $comma) {
            $next = $phpcsFile->findNext(Tokens::$emptyTokens, $comma + 1, $closer, true);

            if ($next !== false) {
                $starts[] = $next;
            }
        }

        foreach ($starts as $token) {
            $this->checkLine($phpcsFile, $token, $base . '    ');
        }

        $this->checkLine($phpcsFile, $closer, $base);
    }

    private function checkLine(File $phpcsFile, int $token, string $expected) : void
    {
        $tokens = $phpcsFile->getTokens();
        $line = $tokens[$token]['line'];
        $previous = $token - 1;

        // only a token that is the first one of its line
        if ($previous < 0 || $tokens[$previous]['line'] === $line && $tokens[$previous]['code'] !== T_WHITESPACE) {
            return;
        }

        if ($tokens[$previous]['code'] === T_WHITESPACE && $tokens[$previous]['line'] === $line) {
            if ($tokens[$previous - 1]['line'] === $line || $tokens[$previous]['content'] === $expected) {
                return;
            }

            $fix = $phpcsFile->addFixableError('An item of an array stands one level deeper than its "[" (the "]" under it).', $token, 'ItemIndent');

            if ($fix === true) {
                $phpcsFile->fixer->replaceToken($previous, $expected);
            }

            return;
        }

        if ($expected === '' || $tokens[$previous]['line'] === $line) {
            return;
        }

        $fix = $phpcsFile->addFixableError('An item of an array stands one level deeper than its "[" (the "]" under it).', $token, 'ItemIndent');

        if ($fix === true) {
            $phpcsFile->fixer->addContentBefore($token, $expected);
        }
    }

    /**
     * @param list<int> $commas
     */
    private function reportOnSharedLine(File $phpcsFile, int $opener, int $closer, array $commas) : void
    {
        $tokens = $phpcsFile->getTokens();

        foreach ($commas as $comma) {
            $next = $phpcsFile->findNext(Tokens::$emptyTokens, $comma + 1, $closer, true);

            if ($next !== false && $tokens[$next]['line'] === $tokens[$comma]['line']) {
                $phpcsFile->addError('Every item of an array with keys belongs on its own line.', $opener, 'KeyedArrayItemsShareALine');

                return;
            }
        }
    }

    /**
     * @param list<int> $commas
     */
    private function fix(File $phpcsFile, int $opener, int $closer, array $commas) : void
    {
        $tokens = $phpcsFile->getTokens();
        $eol = $phpcsFile->eolChar;
        $base = $this->indentOfLine($tokens, $tokens[$opener]['line']);
        $inner = $base . '    ';
        $last = $phpcsFile->findPrevious(Tokens::$emptyTokens, $closer - 1, $opener, true);

        if ($last === false) {
            return;
        }

        $phpcsFile->fixer->beginChangeset();

        // after "[": the first item on a new line
        $this->breakAfter($phpcsFile, $opener, $eol . $inner);

        foreach ($commas as $comma) {
            if ($comma === $last) {
                continue;
            }

            $this->breakAfter($phpcsFile, $comma, $eol . $inner);
        }

        // after the last item: a trailing comma, the "]" on its own line
        if ($tokens[$last]['code'] !== T_COMMA) {
            $phpcsFile->fixer->addContent($last, ',');
        }

        for ($i = $last + 1; $i < $closer; $i++) {
            $phpcsFile->fixer->replaceToken($i, '');
        }

        $phpcsFile->fixer->addContentBefore($closer, $eol . $base);
        $phpcsFile->fixer->endChangeset();
    }

    private function breakAfter(File $phpcsFile, int $token, string $break) : void
    {
        $tokens = $phpcsFile->getTokens();

        if ($tokens[$token + 1]['code'] === T_WHITESPACE) {
            $phpcsFile->fixer->replaceToken($token + 1, $break);

            return;
        }

        $phpcsFile->fixer->addContent($token, $break);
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
