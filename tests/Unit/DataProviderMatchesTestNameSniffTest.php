<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Unit;

use DrevOps\Sniffs\TestingPractices\DataProviderMatchesTestNameSniff;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Unit tests for DataProviderMatchesTestNameSniff.
 */
#[CoversClass(DataProviderMatchesTestNameSniff::class)]
class DataProviderMatchesTestNameSniffTest extends UnitTestCase {

  /**
   * The sniff instance.
   */
  private DataProviderMatchesTestNameSniff $sniff;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->config->sniffs = ['DrevOps.TestingPractices.DataProviderMatchesTestName'];
    $this->ruleset = new Ruleset($this->config);
    $this->sniff = new DataProviderMatchesTestNameSniff();
  }

  /**
   * Tests the register method.
   */
  public function testRegister(): void {
    $result = $this->sniff->register();
    $this->assertEquals([T_FUNCTION], $result);
  }

  /**
   * Tests isTestMethod with valid test method.
   */
  public function testIsTestMethodWithValidTest(): void {
    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('isTestMethod');

    $result = $method->invoke($this->sniff, 'testUserLogin');
    $this->assertTrue($result);
  }

  /**
   * Tests isTestMethod with invalid methods.
   */
  public function testIsTestMethodWithInvalidMethods(): void {
    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('isTestMethod');

    // Not starting with test.
    $this->assertFalse($method->invoke($this->sniff, 'userLogin'));

    // Test not followed by uppercase.
    $this->assertFalse($method->invoke($this->sniff, 'test_user_login'));

    // Helper method.
    $this->assertFalse($method->invoke($this->sniff, 'helperMethod'));
  }

  /**
   * Tests extractTestName method.
   */
  public function testExtractTestName(): void {
    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('extractTestName');

    $result = $method->invoke($this->sniff, 'testUserLogin');
    $this->assertEquals('UserLogin', $result);

    $result = $method->invoke($this->sniff, 'testEmailValidation');
    $this->assertEquals('EmailValidation', $result);
  }

  /**
   * Tests providerMatchesTest with exact matches.
   */
  public function testProviderMatchesTestWithExactMatch(): void {
    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('providerMatchesTest');

    // Exact match.
    $this->assertTrue($method->invoke($this->sniff, 'dataProviderUserLogin', 'UserLogin'));

    // Different prefix.
    $this->assertTrue($method->invoke($this->sniff, 'providerUserLogin', 'UserLogin'));

    // No prefix.
    $this->assertTrue($method->invoke($this->sniff, 'UserLogin', 'UserLogin'));
  }

  /**
   * Tests providerMatchesTest with non-matches.
   */
  public function testProviderMatchesTestWithNonMatch(): void {
    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('providerMatchesTest');

    // Partial match.
    $this->assertFalse($method->invoke($this->sniff, 'dataProviderLogin', 'UserLogin'));

    // With suffix.
    $this->assertFalse($method->invoke($this->sniff, 'dataProviderUserLoginCases', 'UserLogin'));

    // Completely different.
    $this->assertFalse($method->invoke($this->sniff, 'providerAuth', 'UserLogin'));
  }

  /**
   * Tests process method with matching provider.
   */
  public function testProcessWithMatchingProvider(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @dataProvider dataProviderUserLogin
   */
  public function testUserLogin() {}

  public function dataProviderUserLogin() {}
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    $this->assertEmpty($errors);
  }

  /**
   * Tests process method with non-matching provider.
   */
  public function testProcessWithNonMatchingProvider(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @dataProvider dataProviderLogin
   */
  public function testUserLogin() {}

  public function dataProviderLogin() {}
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
    $this->assertStringContainsString('Data provider method "dataProviderLogin"', $error_messages[0]);
    $this->assertStringContainsString('does not match test method "testUserLogin"', $error_messages[0]);
    $this->assertStringContainsString('Expected provider name to end with "UserLogin"', $error_messages[0]);
  }

  /**
   * Tests process method skips non-test methods.
   */
  public function testProcessSkipsNonTestMethods(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  /**
   * @dataProvider someProvider
   */
  public function helperMethod() {}
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    $this->assertEmpty($errors);
  }

  /**
   * Tests process method with external provider.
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
   * Tests isTestClass with function not in class.
   */
  public function testIsTestClassWithFunctionNotInClass(): void {
    $code = <<<'PHP'
<?php
function globalFunction() {}
PHP;

    $file = $this->processCode($code);
    $function_ptr = $this->findFunctionToken($file);

    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('isTestClass');

    $result = $method->invoke($this->sniff, $file, $function_ptr);
    $this->assertFalse($result);
  }

  /**
   * Tests isTestClass with class extending TestCase.
   */
  public function testIsTestClassWithExtendsTestCase(): void {
    $code = <<<'PHP'
<?php
class MyTest extends TestCase {
  public function testSomething() {}
}
PHP;

    $file = $this->processCode($code);
    $function_ptr = $this->findFunctionToken($file);

    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('isTestClass');

    $result = $method->invoke($this->sniff, $file, $function_ptr);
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
    $function_ptr = $this->findFunctionToken($file);

    $reflection = new \ReflectionClass($this->sniff);
    $method = $reflection->getMethod('isTestClass');

    $result = $method->invoke($this->sniff, $file, $function_ptr);
    $this->assertFalse($result);
  }

  /**
   * Tests process method with attribute-based provider.
   */
  public function testProcessWithAttributeProvider(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  #[DataProvider('dataProviderUserLogin')]
  public function testUserLogin() {}

  public function dataProviderUserLogin() {}
}
PHP;

    $file = $this->processCode($code);
    $errors = $file->getErrors();

    $this->assertEmpty($errors);
  }

  /**
   * Tests process method with non-matching attribute provider.
   */
  public function testProcessWithNonMatchingAttributeProvider(): void {
    $code = <<<'PHP'
<?php
class MyTest {
  #[DataProvider('dataProviderLogin')]
  public function testUserLogin() {}

  public function dataProviderLogin() {}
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
    $this->assertStringContainsString('Data provider method "dataProviderLogin"', $error_messages[0]);
    $this->assertStringContainsString('does not match test method "testUserLogin"', $error_messages[0]);
  }

  /**
   * Tests that the message holds no character that a log could interpret.
   *
   * @param string $provider_name
   *   The provider name in the annotation.
   * @param string $expected
   *   The provider name in the message.
   */
  #[DataProvider('dataProviderMessageIsPrintable')]
  public function testMessageIsPrintable(string $provider_name, string $expected): void {
    $file = $this->processCode("<?php\nclass ATest {\n  /**\n   * @dataProvider " . $provider_name . "\n   */\n  public function testUser() {}\n}\n");

    $errors = array_merge(...array_merge(...array_values($file->getErrors())));
    $this->assertCount(1, $errors);
    $this->assertSame('Data provider method "' . $expected . '" does not match test method "testUser". Expected provider name to end with "User"', $errors[0]['message']);
  }

  public static function dataProviderMessageIsPrintable(): array {
    return [
      'method name' => ['provideOther', 'provideOther'],
      'method name with multibyte characters' => ['provideÀé', 'provideÀé'],
      'escape sequence' => ["a\x1b[2Kb", 'a??2Kb'],
      '8-bit control character' => ["a\x9b2Kb", 'a?2Kb'],
      'encoded control character' => ["a\u{9b}2Kb", 'a?2Kb'],
      'logging command' => ['a ##vso[task.prependpath]/b', 'a ??vso?task.prependpath?/b'],
    ];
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
    $file = $this->processCode("<?php\nclass MyTest {\n\n" . $methods . "\n\n}\n");

    $expected = array_map(static fn(string $name): string => sprintf('Data provider method "dataProviderOther" does not match test method "%s". Expected provider name to end with "%s"', $name, substr($name, 4)), $expected);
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
    ];
  }

}
