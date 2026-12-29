<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Unit;

use DrevOps\Helpers\TestClassDetector;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests data provider sniffs against different class declarations.
 */
#[CoversClass(TestClassDetector::class)]
class DataProviderTestClassTest extends UnitTestCase {

  /**
   * Tests whether each of the 3 sniffs checks the class declaration.
   */
  #[DataProvider('dataProviderClassDeclaration')]
  public function testClassDeclaration(string $declaration, bool $expected): void {
    $this->config->sniffs = [
      'DrevOps.TestingPractices.DataProviderPrefix',
      'DrevOps.TestingPractices.DataProviderMatchesTestName',
      'DrevOps.TestingPractices.DataProviderOrder',
    ];
    $this->ruleset = new Ruleset($this->config);

    $code = "<?php\nclass " . $declaration . <<<'PHP'
 {
  public function providerOther() { return []; }

  /**
   * @dataProvider providerOther
   */
  public function testLogin() {}
}
PHP;
    $file = $this->processCode($code);
    $sources = [];
    foreach ($file->getErrors() as $line_errors) {
      foreach ($line_errors as $column_errors) {
        $sources = array_merge($sources, array_column($column_errors, 'source'));
      }
    }

    $this->assertEqualsCanonicalizing($expected ? [
      'DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix',
      'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
      'DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest',
    ] : [], $sources);
  }

  /**
   * Provides class declarations.
   */
  public static function dataProviderClassDeclaration(): array {
    return [
      'short parent' => ['LoginCheck extends TestCase', TRUE],
      'qualified parent' => ['LoginCheck extends Framework\\TestCase', TRUE],
      'fully qualified parent' => ['LoginCheck extends \\PHPUnit\\Framework\\TestCase', TRUE],
      'relative parent' => ['LoginCheck extends namespace\\TestCase', TRUE],
      'test class name' => ['LoginCheckTest', TRUE],
      'test case class name' => ['LoginCheckTestCase', TRUE],
      'non-test parent' => ['LoginCheck extends Framework\\BaseClass', FALSE],
      'parent namespace ends in TestCase' => ['LoginCheck extends TestCase\\BaseClass', FALSE],
      'interface ends in TestCase' => ['LoginCheck extends BaseClass implements TestCase', FALSE],
      'unrelated class' => ['LoginCheck', FALSE],
    ];
  }

}
