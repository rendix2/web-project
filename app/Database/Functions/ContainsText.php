<?php declare(strict_types=1);

namespace App\Database\Functions;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * DQL CONTAINS_TEXT(column, 'text') on PostgreSQL (the grids filter with `CONTAINS_TEXT(...) = true`): does the column contain the text, ignoring
 * case AND accents ("adminrole" finds "ÁdminRole"; the unaccent extension is created by a migration). The text is a TEXT, never a pattern:
 * it used to be `unaccent(column) ~* unaccent('text')`, so a visitor of the grid wrote a regular expression - a backslash or `${7*7}` made
 * PostgreSQL fail ("invalid regular expression") and the grid a 500 (Security/Injection). `strpos()` takes it literally.
 * Compare it as `= true`: the result is a real boolean in PostgreSQL, so `= 1` would fail.
 */
class ContainsText extends FunctionNode
{
    private ?Node $value = null;

    private ?Node $pattern = null;

    public function parse(Parser $parser) : void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->value = $parser->StringPrimary();
        $parser->match(TokenType::T_COMMA);
        $this->pattern = $parser->StringPrimary();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    public function getSql(SqlWalker $sqlWalker) : string
    {
        return sprintf(
            '(strpos(lower(unaccent(CAST(%s AS TEXT))), lower(unaccent(CAST(%s AS TEXT)))) > 0)',
            $this->value?->dispatch($sqlWalker) ?? '',
            $this->pattern?->dispatch($sqlWalker) ?? '',
        );
    }
}
