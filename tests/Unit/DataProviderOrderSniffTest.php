<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Unit;

use DrevOps\Sniffs\TestingPractices\DataProviderOrderSniff;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Unit tests for DataProviderOrderSniff.
 */
#[CoversClass(DataProviderOrderSniff::class)]
class DataProviderOrderSniffTest extends UnitTestCase {

  /**
   * The sniff instance.
   */
  private DataProviderOrderSniff $sniff;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->config->sniffs = ['DrevOps.TestingPractices.DataProviderOrder'];
    $this->ruleset = new Ruleset($this->config);
    $this->sniff = new DataProviderOrderSniff();
  }

  /**
   * Tests the register method.
   */
  public function testRegister(): void {
    $result = $this->sniff->register();
    $this->assertEquals([T_CLASS], $result);
  }

  /**
   * Tests process with correct order.
   */
  public function testProcessWithCorrectOrder(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @dataProvider dataProviderUserLogin
   */
  public function testUserLogin() {}

  public function dataProviderUserLogin() {
    return [];
  }
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    $this->assertEmpty($errors);
  }

  /**
   * Tests process with incorrect order.
   */
  public function testProcessWithIncorrectOrder(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  public function dataProviderUserLogin() {
    return [];
  }

  /**
   * @dataProvider dataProviderUserLogin
   */
  public function testUserLogin() {}
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    $this->assertNotEmpty($errors);

    $error_messages = [];
    foreach ($errors as $line_errors) {
      foreach ($line_errors as $column_errors) {
        foreach ($column_errors as $error) {
          $error_messages[] = $error['message'];
        }
      }
    }

    $this->assertCount(1, $error_messages);
    $this->assertStringContainsString('Data provider method "dataProviderUserLogin"', $error_messages[0]);
    $this->assertStringContainsString('appears before test method "testUserLogin"', $error_messages[0]);
  }

  /**
   * Tests process with helper method between test and provider.
   */
  public function testProcessWithHelperBetweenTestAndProvider(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @dataProvider dataProviderUserLogin
   */
  public function testUserLogin() {}

  private function helperMethod() {}

  public function dataProviderUserLogin() {
    return [];
  }
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    $this->assertEmpty($errors);
  }

  /**
   * Tests process with shared provider used by multiple tests.
   */
  public function testProcessWithSharedProvider(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @dataProvider dataProviderShared
   */
  public function testFirst() {}

  /**
   * @dataProvider dataProviderShared
   */
  public function testSecond() {}

  public function dataProviderShared() {
    return [];
  }
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    // Shared provider after first test is OK.
    $this->assertEmpty($errors);
  }

  /**
   * Tests process with external provider.
   */
  public function testProcessWithExternalProvider(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @dataProvider ExternalClass::providerData
   */
  public function testUserLogin() {}
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    $this->assertEmpty($errors);
  }

  /**
   * Tests process with PHP 8 attribute.
   */
  public function testProcessWithAttribute(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  public function dataProviderUserLogin() {
    return [];
  }

  #[DataProvider('dataProviderUserLogin')]
  public function testUserLogin() {}
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    $this->assertNotEmpty($errors);
  }

  /**
   * Tests process skips non-test classes.
   */
  public function testProcessSkipsNonTestClasses(): void {
    $code = <<<'PHP'
<?php
class MyClass {
  public function dataProviderSomething() {}

  /**
   * @dataProvider dataProviderSomething
   */
  public function doSomething() {}
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    $this->assertEmpty($errors);
  }

  /**
   * Tests isTestClass with test class.
   */
  public function testIsTestClassWithTestClass(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  public function testSomething() {}
}
PHP;

    $file = $this->processCode($code);
    $class_ptr = $this->findClassToken($file);

    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('isTestClass');

    $result = $method->invoke($this->sniff, $file, $class_ptr);
    $this->assertTrue($result);
  }

  /**
   * Tests isTestClass with non-test class.
   */
  public function testIsTestClassWithNonTestClass(): void {
    $code = <<<'PHP'
<?php
class MyClass {
  public function doSomething() {}
}
PHP;

    $file = $this->processCode($code);
    $class_ptr = $this->findClassToken($file);

    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('isTestClass');

    $result = $method->invoke($this->sniff, $file, $class_ptr);
    $this->assertFalse($result);
  }

  /**
   * Tests isTestClass with class extending TestCase.
   */
  public function testIsTestClassWithExtendsTestCase(): void {
    $code = <<<'PHP'
<?php
class MyFeature extends TestCase {
  public function testSomething() {}
}
PHP;

    $file = $this->processCode($code);
    $class_ptr = $this->findClassToken($file);

    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('isTestClass');

    $result = $method->invoke($this->sniff, $file, $class_ptr);
    $this->assertTrue($result);
  }

  /**
   * Tests isTestClass with class extending non-TestCase.
   */
  public function testIsTestClassWithExtendsNonTestCase(): void {
    $code = <<<'PHP'
<?php
class MyClass extends BaseClass {
  public function testSomething() {}
}
PHP;

    $file = $this->processCode($code);
    $class_ptr = $this->findClassToken($file);

    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('isTestClass');

    $result = $method->invoke($this->sniff, $file, $class_ptr);
    $this->assertFalse($result);
  }

  /**
   * Tests providerPosition property default value.
   */
  public function testProviderPositionDefaultValue(): void {
    $this->assertEquals('after', $this->sniff->providerPosition);
  }

  /**
   * Tests providerPosition property can be changed.
   */
  public function testProviderPositionCanBeChanged(): void {
    $this->sniff->providerPosition = 'before';
    $this->assertEquals('before', $this->sniff->providerPosition);
  }

  /**
   * Tests that the providers of the test method, and only those, are checked.
   *
   * @param string $methods
   *   The code of the test methods.
   * @param list<string> $expected
   *   The expected test methods with a violation.
   */
  #[DataProvider('dataProviderProcessFindsProviders')]
  public function testProcessFindsProviders(string $methods, array $expected): void {
    $file = $this->processCode("<?php\nclass MyTest {\n  public static function dataProviderOther() {}\n\n" . $methods . "\n\n}\n");

    $expected = array_map(fn(string $name): string => sprintf('Data provider method "dataProviderOther" (line 3) appears before test method "%s" (line %d). Providers should be defined after their test methods', $name, $file->getTokens()[$this->findFunctionTokenByName($file, $name)]['line']), $expected);
    $this->assertSame($expected, $this->getErrorMessages($file));
  }

  public static function dataProviderProcessFindsProviders(): array {
    return [
      'test without a docblock after a test with a provider' => [
        <<<'PHP'
  /**
   * @dataProvider dataProviderFirst
   */
  public function testFirst($data) {}

  public function testSecond() {}
PHP,
        [],
      ],
      'own attribute after a test with a provider' => [
        <<<'PHP'
  /**
   * @dataProvider dataProviderFirst
   */
  public function testFirst($data) {}

  #[DataProvider('dataProviderOther')]
  public function testSecond($data) {}
PHP,
        ['testSecond'],
      ],
      'attribute before another attribute' => [
        <<<'PHP'
  #[DataProvider('dataProviderOther')]
  #[Group('smoke')]
  public function testLogin($data) {}
PHP,
        ['testLogin'],
      ],
      'attribute before several modifiers' => [
        <<<'PHP'
  #[DataProvider('dataProviderOther')]
  final public static function testLogout($data) {}
PHP,
        ['testLogout'],
      ],
      'fully qualified attribute' => [
        <<<'PHP'
  #[\PHPUnit\Framework\Attributes\DataProvider('dataProviderOther')]
  public function testReset($data) {}
PHP,
        ['testReset'],
      ],
      'qualified attribute' => [
        <<<'PHP'
  #[Attributes\DataProvider('dataProviderOther')]
  public function testReset($data) {}
PHP,
        ['testReset'],
      ],
      'second annotation' => [
        <<<'PHP'
  /**
   * @dataProvider dataProviderPair
   * @dataProvider dataProviderOther
   */
  public function testPair($data) {}
PHP,
        ['testPair'],
      ],
      'same provider in an annotation and an attribute' => [
        <<<'PHP'
  /**
   * @dataProvider dataProviderOther
   */
  #[DataProvider('dataProviderOther')]
  public function testPair($data) {}
PHP,
        ['testPair'],
      ],
      'external providers' => [
        <<<'PHP'
  /**
   * @dataProvider External::dataProviderOther
   */
  #[DataProvider('External::dataProviderOther')]
  #[DataProviderExternal(External::class, 'dataProviderOther')]
  public function testPair($data) {}
PHP,
        [],
      ],
      'test without a docblock after a helper method that names a provider' => [
        <<<'PHP'
  /**
   * @dataProvider dataProviderOther
   */
  public function helper($data) {}

  public function testSecond() {}
PHP,
        [],
      ],
    ];
  }

}
