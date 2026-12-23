<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\Support\UnitTester;

/**
 * `find()` / `findOneBy()` / `findBy()` of a repository only for a search by ONE column, typically the id (decided by the user 2026-12-23,
 * every project): several columns, an order, a limit or a join go through the QueryBuilder (a query that grows is an N+1 waiting to happen).
 * The criteria must be a literal array of ONE key, and `findOneBy()` / `findBy()` take no second argument (order, limit, offset). The
 * magic `findOneByEmail($x)` is one column by its name and stays. `count([...])` is not decided yet (asked), it is not guarded.
 * The parser reads `app/` (the source, no container).
 */
class FindByOneColumnCest
{
    public function theApplicationSearchesByOneColumnOnly(UnitTester $I) : void
    {
        $found = [];
        $scanned = 0;
        $root = dirname(__DIR__, 2) . '/app';

        foreach (Finder::findFiles('*.php')->from($root) as $file) {
            $scanned++;

            foreach ($this->violations(FileSystem::read($file->getPathname())) as $line => $why) {
                $found[] = substr($file->getPathname(), strlen($root) + 1) . ':' . $line . ' ' . $why;
            }
        }

        $I->assertGreaterThan(50, $scanned, 'The scan did not find the application.');
        $I->assertSame([], $found, "Use the QueryBuilder (several columns, an order or a limit):\n" . implode("\n", $found));
    }

    /**
     * The guard itself: a detector that stopped matching would let everything in.
     */
    public function theGuardCatchesSeveralColumnsAnOrderAndNonLiteralCriteria(UnitTester $I) : void
    {
        $forbidden = [
            '$r->findOneBy([\'a\' => 1, \'b\' => 2]);',
            '$r->findBy([\'a\' => 1], [\'id\' => \'ASC\']);',
            '$r->findOneBy([\'a\' => 1], [\'id\' => \'ASC\']);',
            '$r->findBy([\'a\' => 1], null, 10);',
            '$r->findBy($criteria);',
            '$r->findBy([]);',
            '$this->em->getRepository(X::class)->findOneBy([\'a\' => 1, \'b\' => 2]);',
        ];

        foreach ($forbidden as $source) {
            $I->assertNotSame([], $this->violations('<?php ' . $source), 'Must be forbidden: ' . $source);
        }

        $allowed = [
            '$r->findOneBy([\'id\' => $id]);',
            '$r->findBy([\'user\' => $user]);',
            '$r->findOneByEmail($email);',
            '$r->find($id);',
            '$r->findOneBy([$this->primaryKey() => $id]);',
        ];

        foreach ($allowed as $source) {
            $I->assertSame([], $this->violations('<?php ' . $source), 'Must be allowed: ' . $source);
        }
    }

    /**
     * @return array<int, string> the line => what is wrong
     */
    private function violations(string $code) : array
    {
        $statements = (new ParserFactory())->createForNewestSupportedVersion()->parse($code) ?? [];
        $found = [];

        foreach ((new NodeFinder())->findInstanceOf($statements, MethodCall::class) as $call) {
            if (!$call->name instanceof Node\Identifier || !in_array($call->name->toString(), ['findBy', 'findOneBy'], true)) {
                continue;
            }

            $arguments = $call->getArgs();
            $criteria = $arguments[0]->value ?? null;

            if (count($arguments) > 1) {
                $found[$call->getStartLine()] = $call->name->toString() . ' with an order, a limit or an offset';
            } elseif (!$criteria instanceof Array_ || count($criteria->items) !== 1) {
                $found[$call->getStartLine()] = $call->name->toString() . ' without a literal array of exactly one column';
            }
        }

        return $found;
    }
}
