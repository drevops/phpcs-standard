<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Unit;

use DrevOps\Helpers\DataProviderFinder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Unit tests for DataProviderFinder.
 */
#[CoversClass(DataProviderFinder::class)]
class DataProviderFinderTest extends UnitTestCase {

  /**
   * Tests the providers found for the method 'testTarget'.
   *
   * @param string $code
   *   The code of the class body up to the name of the method.
   * @param list<string> $expected
   *   The expected provider names.
   */
  #[DataProvider('dataProviderFind')]
  public function testFind(string $code, array $expected): void {
    $file = $this->processCode("<?php\nclass MyTest {\n" . $code . " testTarget() {}\n}\n");

    $providers = (new DataProviderFinder())->find($file, $this->findFunctionTokenByName($file, 'testTarget'));

    $this->assertSame($expected, array_values($providers));
  }

  public static function dataProviderFind(): array {
    return [
      // Scope of the lookup.
      'no docblock and no attribute' => ['public function', []],
      'docblock of another method' => ["/** @dataProvider other */\npublic function other() {}\npublic function", []],
      'attribute of another method' => ["#[DataProvider('other')]\npublic function other() {}\npublic function", []],
      'docblock and attribute of an abstract method' => ["/** @dataProvider other */\n#[DataProvider('other')]\nabstract function other();\npublic function", []],
      'docblock and attribute of a property' => ["/** @dataProvider other */\n#[DataProvider('other')]\npublic \$other;\npublic function", []],
      'docblock before the last docblock' => ["/** @dataProvider other */\n/** Text. */\npublic function", []],
      'attribute before the last docblock' => ["/** @dataProvider other */\n#[DataProvider('own')]\n/** @dataProvider last */\npublic function", ['own', 'last']],

      // Annotations.
      'annotation' => ["/**\n * @dataProvider own\n */\npublic function", ['own']],
      'annotation in a single line docblock' => ["/** @dataProvider own */\npublic function", ['own']],
      'several annotations' => ["/**\n * @dataProvider first\n * @group smoke\n * @dataProvider second\n */\npublic function", ['first', 'second']],
      'annotation without a name' => ["/**\n * @dataProvider\n */\npublic function", []],
      'annotation without a name before another annotation' => ["/**\n * @dataProvider\n * @dataProvider own\n */\npublic function", ['own']],
      'other tags' => ["/**\n * @param string \$value\n * @return void\n */\npublic function", []],
      'external annotation' => ["/**\n * @dataProvider External::other\n * @dataProvider own\n */\npublic function", ['own']],

      // Attributes.
      'attribute' => ["#[DataProvider('own')]\npublic function", ['own']],
      'attribute with double quotes' => ["#[DataProvider(\"own\")]\npublic function", ['own']],
      'attribute in another case' => ["#[dataprovider('own')]\npublic function", ['own']],
      'several attributes' => ["#[DataProvider('first')]\n#[DataProvider('second')]\npublic function", ['first', 'second']],
      'several attributes in a group' => ["#[Group('a', [1, 2]), DataProvider('first'), Test, DataProvider('second')]\npublic function", ['first', 'second']],
      'qualified attribute' => ["#[Attributes\\DataProvider('own')]\npublic function", ['own']],
      'fully qualified attribute' => ["#[\\PHPUnit\\Framework\\Attributes\\DataProvider('own')]\npublic function", ['own']],
      'fully qualified attribute of another package' => ["#[\\Acme\\DataProvider('other')]\npublic function", []],
      'attribute with a similar name' => ["#[MyDataProvider('other')]\npublic function", []],
      'attribute with a data provider in its arguments' => ["#[Group(new DataProvider('other'))]\npublic function", []],
      'attribute without parentheses' => ["#[DataProvider]\npublic function", []],
      'attribute without arguments' => ["#[DataProvider()]\npublic function", []],
      'attribute with a second argument' => ["#[DataProvider('own', FALSE)]\npublic function", ['own']],
      'attribute with a trailing comma' => ["#[DataProvider(\n  // Comment.\n  'own',\n)]\npublic function", ['own']],
      'attribute with doc comments in its arguments' => ["#[DataProvider(/** @see other */ 'own' /** Text. */)]\npublic function", ['own']],
      'attribute with a named argument' => ["#[DataProvider(methodName: 'own')]\npublic function", ['own']],
      'attribute with named arguments in another order' => ["#[DataProvider(validateArgumentCount: FALSE, methodName: 'own')]\npublic function", ['own']],
      'attribute without the named argument' => ["#[DataProvider(other: 'other')]\npublic function", []],
      'attribute with a constant' => ["#[DataProvider(self::NAME)]\npublic function", []],
      'attribute with an expression' => ["#[DataProvider('other' . 'name')]\npublic function", []],
      'external attributes' => ["#[DataProvider('External::other')]\n#[DataProviderExternal(External::class, 'other')]\npublic function", []],

      // Method header.
      'annotation and attribute' => ["/** @dataProvider first */\n#[DataProvider('second')]\npublic function", ['first', 'second']],
      'attribute before an annotation' => ["#[DataProvider('first')]\n/** @dataProvider second */\npublic function", ['first', 'second']],
      'same name in an annotation and an attribute' => ["/** @dataProvider own */\n#[DataProvider('own')]\npublic function", ['own', 'own']],
      'no modifiers' => ["#[DataProvider('own')]\nfunction", ['own']],
      'several modifiers' => ["#[DataProvider('own')]\nfinal protected static function", ['own']],
      'abstract private' => ["#[DataProvider('own')]\nabstract private function", ['own']],
      'comments and blank lines' => ["/** @dataProvider first */\n\n// Comment.\n#[DataProvider('second')]\n\n\n/* Comment. */\n// phpcs:ignore Foo.Bar.Baz\npublic /* Comment. */ function", ['first', 'second']],
      'reference' => ["#[DataProvider('own')]\npublic function &", ['own']],
      'unclosed parenthesis in an attribute' => ["#[DataProvider('other']\npublic function", []],
    ];
  }

  /**
   * Tests that an attribute with an unknown name is found.
   *
   * @param string $attribute
   *   The code before the method.
   * @param bool $expected
   *   Whether the name of a provider is unknown.
   */
  #[DataProvider('dataProviderHasUnknownName')]
  public function testHasUnknownName(string $attribute, bool $expected): void {
    $file = $this->processCode("<?php\nclass MyTest {\n" . $attribute . "\npublic function testTarget() {}\n}\n");

    $this->assertSame($expected, (new DataProviderFinder())->hasUnknownName($file, $this->findFunctionToken($file)));
  }

  public static function dataProviderHasUnknownName(): array {
    return [
      'no attribute' => ['', FALSE],
      'annotation' => ['/** @dataProvider own */', FALSE],
      'string' => ["#[DataProvider('own')]", FALSE],
      'named argument' => ["#[DataProvider(methodName: 'own')]", FALSE],
      'constant' => ['#[DataProvider(self::NAME)]', TRUE],
      'constant after a string' => ["#[DataProvider('own'), DataProvider(self::NAME)]", TRUE],
      'named constant' => ['#[DataProvider(methodName: self::NAME)]', TRUE],
      'expression' => ["#[DataProvider('own' . 'name')]", TRUE],
      'heredoc' => ["#[DataProvider(<<<A\nown\nA)]", TRUE],
      'escape sequence' => ['#[DataProvider("\x6fwn")]', TRUE],
      'no arguments' => ['#[DataProvider()]', TRUE],
      'attribute of another package' => ['#[\Acme\DataProvider(self::NAME)]', FALSE],
      'another attribute' => ['#[Group(self::NAME)]', FALSE],
      'external' => ["#[DataProviderExternal(External::class, 'own')]", FALSE],
      'external in fully qualified form' => ["#[\PHPUnit\Framework\Attributes\DataProviderExternal(External::class, self::NAME)]", TRUE],
      'external of another package' => ['#[\Acme\DataProviderExternal(External::class, self::NAME)]', FALSE],
      'external with a third argument' => ["#[DataProviderExternal(External::class, 'own', FALSE)]", FALSE],
      'external with a named method' => ["#[DataProviderExternal(External::class, methodName: 'own')]", FALSE],
      'external with named arguments' => ["#[DataProviderExternal(methodName: 'own', className: External::class)]", FALSE],
      'external with a comment and a trailing comma' => ["#[DataProviderExternal(\n  // Comment, text.\n  External::class,\n  'own',\n)]", FALSE],
      'external with a constant' => ['#[DataProviderExternal(External::class, self::NAME)]', TRUE],
      'external with an expression' => ["#[DataProviderExternal(External::class, 'own' . 'name')]", TRUE],
      'external with an escape sequence' => ['#[DataProviderExternal(External::class, "\x6fwn")]', TRUE],
      'external with a backslash in the class name' => ["#[DataProviderExternal('Acme\\External', 'own')]", FALSE],
      'external with a named constant' => ['#[DataProviderExternal(methodName: self::NAME, className: External::class)]', TRUE],
      'external without a method' => ['#[DataProviderExternal(External::class)]', TRUE],
      'external without arguments' => ['#[DataProviderExternal()]', TRUE],
    ];
  }

  /**
   * Tests that names are keyed by the token that holds them.
   */
  public function testFindKeys(): void {
    $file = $this->processCode("<?php\nclass MyTest {\n/** @dataProvider first */\n#[DataProvider('second')]\npublic function testTarget() {}\n}\n");

    $providers = (new DataProviderFinder())->find($file, $this->findFunctionToken($file));

    $this->assertSame([
      $this->findTokenByCode($file, T_DOC_COMMENT_STRING) => 'first',
      $this->findTokenByCode($file, T_CONSTANT_ENCAPSED_STRING) => 'second',
    ], $providers);
  }

}
