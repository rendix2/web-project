<?php declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * The two sniffs of the project (`tools/phpcs/Rendix2`): a chain of calls and an array with keys, each item on its own line. The test runs
 * phpcbf on a small file and compares the result.
 */
class CodingStandardSniffsCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('cases')]
    public function sniffRewritesTheCode(UnitTester $I, Example $example) : void
    {
        $sniff = $example[0];
        $before = $example[1];
        $after = $example[2];
        assert(is_string($sniff) && is_string($before) && is_string($after));

        $root = dirname(__DIR__, 2);
        // not in /tmp, temp/ or tests/_output: the ruleset does not check those paths
        $directory = $root . '/sniff-sample-' . getmypid();
        mkdir($directory, 0777, true);
        $file = $directory . '/Sample.php';
        file_put_contents($file, "<?php declare(strict_types=1);\n" . $before);
        exec(
            escapeshellarg($root . '/vendor/bin/phpcbf') . ' --standard=' . escapeshellarg($root . '/ruleset.xml') . ' --sniffs=' . $sniff . ' '
            . escapeshellarg($file) . ' 2>&1',
        );

        $result = (string) file_get_contents($file);
        unlink($file);
        rmdir($directory);

        $I->assertSame("<?php declare(strict_types=1);\n" . $after, $result);
    }

    /**
     * @return list<array{string, string, string}>
     */
    protected function cases() : array
    {
        $keyed = 'Rendix2.Formatting.KeyedArrayOneItemPerLine';
        $chain = 'Rendix2.Formatting.MethodChainOnNewLine';
        $argument = 'Rendix2.Formatting.MultiLineArgumentOnOwnLines';

        return [
            [$keyed, "\$a = ['user' => \$id, 'token' => \$hash];\n", "\$a = [\n    'user' => \$id,\n    'token' => \$hash,\n];\n"],
            [$keyed, "\$a = ['x', 'y'];\n", "\$a = ['x', 'y'];\n"],
            [$keyed, "\$a = ['user' => \$id];\n", "\$a = ['user' => \$id];\n"],
            [
                $chain,
                "\$r = \$this->em\n    ->getRepository(X::class)->findOneBy(\$a);\n",
                "\$r = \$this->em\n    ->getRepository(X::class)\n    ->findOneBy(\$a);\n",
            ],
            [
                $argument,
                "\$r = \$this->em\n    ->findOneBy([\n        'id' => \$id,\n    ]);\n",
                "\$r = \$this->em\n    ->findOneBy(\n        [\n            'id' => \$id,\n        ],\n    );\n",
            ],
            [
                $argument,
                "\$a = \$b->add(Html::el(\n    'i',\n    \$x,\n));\n",
                "\$a = \$b->add(\n    Html::el(\n        'i',\n        \$x,\n    ),\n);\n",
            ],
            [
                $argument,
                "\$g->setRowCallback(function (\$item) : void {\n    \$item->run();\n});\n",
                "\$g->setRowCallback(\n    function (\$item) : void {\n        \$item->run();\n    },\n);\n",
            ],
            [$argument, "\$r = \$this->em->find([1, 2]);\n", "\$r = \$this->em->find([1, 2]);\n"],
            [
                $argument,
                "\$a = Html::el('i', [\n    'class' => \$icon,\n]);\n",
                "\$a = Html::el(\n    'i',\n    [\n        'class' => \$icon,\n    ],\n);\n",
            ],
            [$chain, "\$r = \$this->em->find(X::class, 1);\n", "\$r = \$this->em->find(X::class, 1);\n"],
            [$chain, "\$r = new Foo()->bar()\n    ->baz();\n", "\$r = new Foo()->bar()\n    ->baz();\n"],
        ];
    }
}
