<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Unit;

use DrevOps\PhpcsStandard\Tests\Functional\DataProviderPrefixSniffFunctionalTest;
use DrevOps\Sniffs\TestingPractices\DataProviderPrefixSniff;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;

/**
 * Unit tests for DataProviderPrefixSniff.
 */
#[CoversClass(DataProviderPrefixSniff::class)]
class DataProviderPrefixSniffTest extends UnitTestCase {

  /**
   * The sniff instance.
   */
  private DataProviderPrefixSniff $sniff;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->config->sniffs = ['DrevOps.TestingPractices.DataProviderPrefix'];
    $this->ruleset = new Ruleset($this->config);
    $this->sniff = new DataProviderPrefixSniff();
  }

  /**
   * Tests the register method.
   */
  public function testRegister(): void {
    $result = $this->sniff->register();
    $this->assertEquals([T_FUNCTION], $result);
  }

  /**
   * Tests findDataProviders method.
   */
  public function testFindDataProviders(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @dataProvider providerTestData
   */
  public function testSomething($data) {}

  /**
   * @dataProvider anotherProvider
   */
  public function testAnother($data) {}

  public function providerTestData() {
    return [['data']];
  }

  public function anotherProvider() {
    return [['data']];
  }
}
PHP;

    $file = $this->processCode($code);

    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('findDataProviders');

    $result = $method->invoke($this->sniff, $file);
    $this->assertIsArray($result);

    $this->assertSame([
      $this->findTokenByCode($file, T_DOC_COMMENT_STRING) => 'providerTestData',
      $this->findTokenByCode($file, T_DOC_COMMENT_STRING, 2) => 'anotherProvider',
    ], $result);
  }

  /**
   * Tests findDataProviders with external class references.
   */
  public function testFindDataProvidersSkipsExternalReferences(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @dataProvider ExternalClass::providerData
   */
  public function testSomething($data) {}

  /**
   * @dataProvider localProvider
   */
  public function testAnother($data) {}
}
PHP;

    $file = $this->processCode($code);

    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('findDataProviders');

    $result = $method->invoke($this->sniff, $file);
    $this->assertIsArray($result);

    $this->assertSame(['localProvider'], array_values($result));
  }

  /**
   * Tests hasCorrectPrefix method with correct prefix.
   */
  public function testHasCorrectPrefixWithCorrectPrefix(): void {
    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('hasCorrectPrefix');

    $result = $method->invoke($this->sniff, 'dataProviderTest');
    $this->assertTrue($result);
  }

  /**
   * Tests hasCorrectPrefix method with wrong prefix.
   */
  public function testHasCorrectPrefixWithWrongPrefix(): void {
    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('hasCorrectPrefix');

    $result = $method->invoke($this->sniff, 'providerTest');
    $this->assertFalse($result);
  }

  /**
   * Tests hasCorrectPrefix with custom prefix.
   */
  public function testHasCorrectPrefixWithCustomPrefix(): void {
    $this->sniff->prefix = 'provider';

    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('hasCorrectPrefix');

    $result = $method->invoke($this->sniff, 'providerTest');
    $this->assertTrue($result);
  }

  /**
   * Tests suggestName method with "provider" prefix.
   */
  public function testSuggestNameWithProviderPrefix(): void {
    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('suggestName');

    $result = $method->invoke($this->sniff, 'providerTestData');
    $this->assertEquals('dataProviderTestData', $result);
  }

  /**
   * Tests suggestName method with "provide" prefix.
   */
  public function testSuggestNameWithProvidePrefix(): void {
    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('suggestName');

    $result = $method->invoke($this->sniff, 'provideTestData');
    $this->assertEquals('dataProviderTestData', $result);
  }

  /**
   * Tests suggestName method with "data" prefix.
   */
  public function testSuggestNameWithDataPrefix(): void {
    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('suggestName');

    $result = $method->invoke($this->sniff, 'dataForTest');
    $this->assertEquals('dataProviderForTest', $result);
  }

  /**
   * Tests suggestName method with "get" prefix.
   */
  public function testSuggestNameWithGetPrefix(): void {
    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('suggestName');

    $result = $method->invoke($this->sniff, 'getTestData');
    $this->assertEquals('dataProviderTestData', $result);
  }

  /**
   * Tests suggestName method with no known prefix.
   */
  public function testSuggestNameWithNoKnownPrefix(): void {
    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('suggestName');

    $result = $method->invoke($this->sniff, 'testCases');
    $this->assertEquals('dataProviderTestCases', $result);
  }

  /**
   * Tests process method with valid data provider name.
   */
  public function testProcessWithValidDataProviderName(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @dataProvider dataProviderTestData
   */
  public function testSomething($data) {}

  public function dataProviderTestData() {
    return [['data']];
  }
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    $this->assertEmpty($errors);
  }

  /**
   * Tests process method with invalid data provider name.
   */
  public function testProcessWithInvalidDataProviderName(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @dataProvider providerTestData
   */
  public function testSomething($data) {}

  public function providerTestData() {
    return [['data']];
  }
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
    $this->assertStringContainsString('Data provider method "providerTestData"', $error_messages[0]);
    $this->assertStringContainsString('should start with prefix "dataProvider"', $error_messages[0]);
    $this->assertStringContainsString('suggested name: "dataProviderTestData"', $error_messages[0]);
  }

  /**
   * Tests process method skips non-test classes.
   */
  public function testProcessSkipsNonTestClasses(): void {
    $code = <<<'PHP'
<?php
class MyClass {
  /**
   * @dataProvider providerData
   */
  public function doSomething($data) {}

  public function providerData() {
    return [['data']];
  }
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    $this->assertEmpty($errors);
  }

  /**
   * Tests process method with multiple invalid providers.
   */
  public function testProcessWithMultipleInvalidProviders(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @dataProvider providerOne
   */
  public function testOne($data) {}

  /**
   * @dataProvider providerTwo
   */
  public function testTwo($data) {}

  public function providerOne() {
    return [['data']];
  }

  public function providerTwo() {
    return [['data']];
  }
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

    $this->assertCount(2, $error_messages);
  }

  /**
   * Tests process method with method that is not a data provider.
   */
  public function testProcessSkipsNonDataProviderMethods(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  public function testSomething() {}

  public function helperMethod() {}

  public function providerNotUsed() {
    return [['data']];
  }
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    $this->assertEmpty($errors);
  }

  /**
   * Tests findDataProviders with other doc comment tags.
   */
  public function testFindDataProvidersWithOtherDocTags(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @param string $data
   * @return void
   * @group someGroup
   */
  public function testSomething($data) {}
}
PHP;

    $file = $this->processCode($code);

    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('findDataProviders');

    $result = $method->invoke($this->sniff, $file);
    $this->assertIsArray($result);
    $this->assertEmpty($result);
  }

  /**
   * Tests findDataProviders with dataProvider annotation without method name.
   */
  public function testFindDataProvidersWithEmptyMethodName(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @dataProvider
   */
  public function testSomething($data) {}
}
PHP;

    $file = $this->processCode($code);

    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('findDataProviders');

    $result = $method->invoke($this->sniff, $file);
    $this->assertIsArray($result);
    $this->assertEmpty($result);
  }

  /**
   * Tests suggestName with method name that has only a common prefix.
   */
  public function testSuggestNameWithOnlyPrefix(): void {
    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('suggestName');

    // Test with "provider" only - should keep it.
    $result = $method->invoke($this->sniff, 'provider');
    $this->assertEquals('dataProviderProvider', $result);

    // Test with "data" only - should keep it.
    $result = $method->invoke($this->sniff, 'data');
    $this->assertEquals('dataProviderData', $result);
  }

  /**
   * Tests process method with anonymous function/closure.
   */
  public function testProcessWithAnonymousFunction(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  public function testWithClosure() {
    $closure = function() {
      return true;
    };
  }
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    $this->assertEmpty($errors);
  }

  /**
   * Tests that a provider is renamed with every reference, or not at all.
   *
   * @param string $code
   *   The code to fix.
   * @param string $expected
   *   The fixed code.
   */
  #[DataProviderExternal(DataProviderPrefixSniffFunctionalTest::class, 'dataProviderRename')]
  public function testRename(string $code, string $expected): void {
    $this->assertSame("<?php\n" . $expected . "\n", $this->fixCode("<?php\n" . $code . "\n"));
  }

  /**
   * Tests that a provider without a safe rename is reported as not fixable.
   *
   * @param string $code
   *   The code where every violation has the same message.
   */
  #[DataProviderExternal(DataProviderPrefixSniffFunctionalTest::class, 'dataProviderUnsafeRename')]
  public function testUnsafeRename(string $code): void {
    $file = $this->processCode("<?php\n" . $code . "\n");

    $this->assertSame(['Data provider method "provideUser" should start with prefix "dataProvider", suggested name: "dataProviderUser"'], array_values(array_unique($this->getErrorMessages($file))));
    $this->assertSame(0, $file->getFixableCount());
  }

  /**
   * Tests that a provider is reported in a parent and in a child test class.
   */
  public function testProcessReportsRelatedClasses(): void {
    $file = $this->processCode("<?php\nabstract class ATest {\n#[DataProvider('provideUser')]\npublic function testUser(\$user) {}\nabstract public static function provideUser();\n}\nclass BTest extends ATest {\npublic static function provideUser() {}\n}\n");

    $this->assertSame([5, 8], array_keys($file->getErrors()));
    $this->assertSame(0, $file->getFixableCount());
  }

  /**
   * Tests which methods count as data providers.
   *
   * @param string $code
   *   The code of a class body with the method 'provideUser'.
   * @param bool $is_provider
   *   Whether the sniff reports the method.
   */
  #[DataProvider('dataProviderProcessFindsProvider')]
  public function testProcessFindsProvider(string $code, bool $is_provider): void {
    $file = $this->processCode("<?php\nclass ATest {\n" . $code . "\npublic static function provideUser() {}\n}\n");

    $expected = $is_provider ? ['Data provider method "provideUser" should start with prefix "dataProvider", suggested name: "dataProviderUser"'] : [];
    $this->assertSame($expected, $this->getErrorMessages($file));
  }

  public static function dataProviderProcessFindsProvider(): array {
    $test = ' public function testUser($user) {}';

    return [
      'annotation' => ['/** @dataProvider provideUser */' . $test, TRUE],
      'attribute' => ["#[DataProvider('provideUser')]" . $test, TRUE],
      'annotation and attribute' => ["/** @dataProvider provideUser */ #[DataProvider('provideUser')]" . $test, TRUE],
      'annotation and attribute of another provider' => ["/** @dataProvider provideUser */ #[DataProvider('dataProviderOther')]" . $test, TRUE],
      'annotation before a comment and an attribute' => ["/** @dataProvider provideUser */\n// Comment.\n#[Group('smoke')]\nfinal" . $test, TRUE],
      'annotation of a method without the test prefix' => ['/** @dataProvider provideUser */ public function user($user) {}', TRUE],
      'annotation of a nested method' => ['public function f() { return new class { /** @dataProvider provideUser */' . $test . ' }; }', TRUE],
      'annotation in the last of 2 docblocks' => ['/** Text. */ /** @dataProvider provideUser */' . $test, TRUE],
      'annotation in the first of 2 docblocks' => ['/** @dataProvider provideUser */ /** Text. */' . $test, FALSE],
      'annotation of a property' => ['/** @dataProvider provideUser */ public $user;', FALSE],
      'annotation of a constant' => ['/** @dataProvider provideUser */ const USER = 1;', FALSE],
      'annotation in a method body' => ['public function f() { /** @dataProvider provideUser */ return 1; }', FALSE],
      'annotation of a closure' => ['public function f() { return /** @dataProvider provideUser */ function () {}; }', FALSE],
      'annotation without a declaration' => ['/** @dataProvider provideUser */ use ATrait;', FALSE],
      'annotation in another letter case' => ['/** @dataProvider PROVIDEUSER */' . $test, FALSE],
      'attribute in another letter case' => ["#[DataProvider('PROVIDEUSER')]" . $test, FALSE],
      'external annotation' => ['/** @dataProvider External::provideUser */' . $test, FALSE],
      'external attribute' => ["#[DataProviderExternal(External::class, 'provideUser')]" . $test, FALSE],
      'attribute of another package' => ['#[\Acme\DataProvider(\'provideUser\')]' . $test, FALSE],
      'attribute with an expression' => ["#[DataProvider('provide' . 'User')]" . $test, FALSE],
      'attribute with a constant' => ['#[DataProvider(self::USER)]' . $test, FALSE],
    ];
  }

  /**
   * Tests that a class is checked by its name or the name of its parent.
   *
   * @param string $header
   *   The class header.
   * @param bool $is_checked
   *   Whether the sniff checks the class.
   */
  #[DataProvider('dataProviderProcessChecksTestClass')]
  public function testProcessChecksTestClass(string $header, bool $is_checked): void {
    $file = $this->processCode("<?php\n" . $header . " {\n  public static function providerOther() {}\n  /** @dataProvider providerOther */\n  public function testLogin(\$data) {}\n}\n");

    $expected = $is_checked ? ['Data provider method "providerOther" should start with prefix "dataProvider", suggested name: "dataProviderOther"'] : [];
    $this->assertSame($expected, $this->getErrorMessages($file));
  }

}
