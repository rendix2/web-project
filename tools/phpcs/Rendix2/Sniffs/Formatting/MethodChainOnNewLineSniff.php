<?php declare(strict_types=1);

namespace Rendix2\Sniffs\Formatting;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

/**
 * A chain of calls on a line that is longer than the limit has every `->` that follows a call on its own line, indented by 4 spaces
 * more than the line:
 *
 *     $this->service($a)->remember($b)->other($c);          // 175 characters
 *
 *     $this->service($a)
 *         ->remember($b)
 *         ->other($c);
 *
 * The first call on the variable stays on the line of the object (`$this->service()`), a property stays with it (`$this->em`) and the
 * call after it moves (`->getRepository()`). A short chain on one line is left alone (the sniff looks at lines over `lineLimit`, the same limit
 * as Generic.Files.LineLength), but a chain that already goes on below is split completely. phpcbf fixes it;
 * a call whose arguments are still too long is then split by SlevomatCodingStandard.Functions.RequireMultiLineCall.
 */
final class MethodChainOnNewLineSniff implements Sniff
{
    /** @var int the line is split when it has more characters than this (keep it equal to Generic.Files.LineLength) */
    public $lineLimit = 160;

    public function register() : array
    {
        return [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR];
    }

    public function process(File $phpcsFile, $stackPtr) : void
    {
        $tokens = $phpcsFile->getTokens();
        $previous = $phpcsFile->findPrevious(Tokens::$emptyTokens, $stackPtr - 1, null, true);

        // only a METHOD CALL link is moved (`->name(`), a property (`->em`) stays with its object
        $name = $phpcsFile->findNext(Tokens::$emptyTokens, $stackPtr + 1, null, true);
        $paren = $name === false ? false : $phpcsFile->findNext(Tokens::$emptyTokens, $name + 1, null, true);

        if ($paren === false || $tokens[$paren]['code'] !== T_OPEN_PARENTHESIS) {
            return;
        }

        // it follows a call (`foo()->bar()`) or a property of the chain (`$this->em->bar()`), not the variable itself (`$this->bar()`)
        $afterCall = $previous !== false && $tokens[$previous]['code'] === T_CLOSE_PARENTHESIS;
        $beforeProperty = $previous === false ? false : $phpcsFile->findPrevious(Tokens::$emptyTokens, $previous - 1, null, true);
        $afterProperty = $previous !== false
            && $tokens[$previous]['code'] === T_STRING
            && $beforeProperty !== false
            && in_array($tokens[$beforeProperty]['code'], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true);

        if ($previous === false || $tokens[$previous]['line'] !== $tokens[$stackPtr]['line'] || ($afterCall === false && $afterProperty === false)) {
            return;
        }

        // `new Foo()->bar()`: the constructor is not a link of the chain
        $opener = $afterCall ? ($tokens[$previous]['parenthesis_opener'] ?? null) : null;
        $beforeCall = $opener === null ? false : $phpcsFile->findPrevious(Tokens::$emptyTokens, $opener - 1, null, true);
        $beforeName = $beforeCall === false ? false : $phpcsFile->findPrevious(Tokens::$emptyTokens, $beforeCall - 1, null, true);

        if ($beforeName !== false && $tokens[$beforeName]['code'] === T_NEW) {
            return;
        }

        // nothing but whitespace between `)` and `->` on this line
        if ($previous !== $stackPtr - 1 && $tokens[$stackPtr - 1]['code'] !== T_WHITESPACE) {
            return;
        }

        $line = $tokens[$stackPtr]['line'];

        // the chain goes on below (a later link starts a later line or has arguments over several lines): every link on its own line
        $cursor = $tokens[$paren]['parenthesis_closer'] ?? null;
        // this call's own arguments go over several lines
        $continuesBelow = $cursor !== null && $tokens[$cursor]['line'] > $line;

        while ($cursor !== null && $continuesBelow === false) {
            $following = $phpcsFile->findNext(Tokens::$emptyTokens, $cursor + 1, null, true);

            if ($following === false || !in_array($tokens[$following]['code'], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)) {
                break;
            }

            if ($tokens[$following]['line'] > $tokens[$cursor]['line']) {
                $continuesBelow = true;
                break;
            }

            $nextName = $phpcsFile->findNext(Tokens::$emptyTokens, $following + 1, null, true);
            $nextParen = $nextName === false ? false : $phpcsFile->findNext(Tokens::$emptyTokens, $nextName + 1, null, true);

            if ($nextParen === false || $tokens[$nextParen]['code'] !== T_OPEN_PARENTHESIS) {
                break;
            }

            $cursor = $tokens[$nextParen]['parenthesis_closer'] ?? null;

            if ($cursor !== null && $tokens[$cursor]['line'] > $tokens[$stackPtr]['line']) {
                $continuesBelow = true;
                break;
            }
        }

        // the line itself starts with a link (`->getRepository(...)->findOneBy(...)`): the chain is already broken above
        $first = $stackPtr;

        while ($first > 0 && $tokens[$first - 1]['line'] === $line) {
            $first--;
        }

        $first = $phpcsFile->findNext(T_WHITESPACE, $first, null, true);
        $startsWithLink = $first !== false && in_array($tokens[$first]['code'], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true);

        if ($continuesBelow === false && $startsWithLink === false && $this->lengthOfLine($tokens, $line) <= (int) $this->lineLimit) {
            return;
        }

        $fix = $phpcsFile->addFixableError('Put every "->" of a chain on a line that is too long on its own line.', $stackPtr, 'ChainLinkOnSameLine');

        if ($fix !== true) {
            return;
        }

        // a line that already starts with a link keeps its indent, the first link of a chain goes one level deeper
        $indent = $this->indentOfLine($tokens, $line) . ($startsWithLink ? '' : '    ');
        $phpcsFile->fixer->beginChangeset();

        // whitespace between `)` and `->` goes, a new line with the indent comes
        for ($i = $previous + 1; $i < $stackPtr; $i++) {
            $phpcsFile->fixer->replaceToken($i, '');
        }

        $phpcsFile->fixer->addContentBefore($stackPtr, $phpcsFile->eolChar . $indent);
        $phpcsFile->fixer->endChangeset();
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     */
    private function lengthOfLine(array $tokens, int $line) : int
    {
        $length = 0;

        foreach ($tokens as $token) {
            if ($token['line'] === $line) {
                $length += $token['length'];
            } elseif ($token['line'] > $line) {
                break;
            }
        }

        return $length;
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
