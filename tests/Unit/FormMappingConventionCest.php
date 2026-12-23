<?php declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\UnitTester;

/**
 * The form <-> entity mapping lives in `app/Forms/Mapper/XFormMapper`: every mapper has a Unit test, and the admin presenters do not
 * set the defaults of an entity form / write form values onto an entity themselves.
 */
class FormMappingConventionCest
{
    public function everyMapperHasUnitTest(UnitTester $I) : void
    {
        $missing = [];

        $files = glob(__DIR__ . '/../../app/Forms/Mapper/*FormMapper.php');

        foreach ($files as $file) {
            $name = basename($file, '.php');

            if (!is_file(__DIR__ . '/Forms/Mapper/' . $name . 'Cest.php')) {
                $missing[] = $name;
            }
        }

        $I->assertSame([], $missing, 'A mapper needs tests/Unit/Forms/Mapper/<Name>Cest.php: ' . implode(', ', $missing));
    }

    public function presentersMapThroughTheMappers(UnitTester $I) : void
    {
        $violations = [];

        // the presenters and the grids (the inline edit of a grid is a form too: `$container->setDefaults(` in `onSetDefaults`)
        $files = glob(__DIR__ . '/../../app/UI/{Admin,Web}/{*,*/*}/*{Presenter,Grid}.php', GLOB_BRACE);

        foreach ($files as $file) {
            $source = (string) file_get_contents($file);

            // `$this['editForm']->setDefaults(` = the entity's fields copied into the form by hand
            if (preg_match('~\$this\[\'\w+Form\'\]->setDefaults\(|\$container->setDefaults\(~', $source) === 1) {
                $violations[] = str_replace(__DIR__ . '/../../', '', $file);
            }
        }

        $I->assertSame([], $violations, 'Use the XFormMapper::fill() in: ' . implode(', ', $violations));
    }
}
