<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Unit;

use DrevOps\Helpers\TestClassDetector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Unit tests for TestClassDetector.
 */
#[CoversClass(TestClassDetector::class)]
class TestClassDetectorTest extends UnitTestCase {

  /**
   * Tests the check from a class token and from a method of the class.
   *
   * @param string $header
   *   The class header.
   * @param bool $expected
   *   Whether the class is a test class.
   */
  #[DataProvider('dataProviderProcessChecksTestClass')]
  public function testChecksTestClass(string $header, bool $expected): void {
    $file = $this->processCode("<?php\n" . $header . " {\n  public function run() {}\n}\n");
    $detector = new TestClassDetector();

    $this->assertSame($expected, $detector->isTestClass($file, $this->findClassToken($file)));
    $this->assertSame($expected, $detector->isTestClass($file, $this->findFunctionToken($file)));
  }

  /**
   * Tests the check from the function 'target'.
   *
   * @param string $code
   *   The code to check.
   * @param bool $expected
   *   Whether the enclosing class is a test class.
   */
  #[DataProvider('dataProviderIsTestClass')]
  public function testIsTestClass(string $code, bool $expected): void {
    $file = $this->processCode("<?php\n" . $code . "\n");

    $this->assertSame($expected, (new TestClassDetector())->isTestClass($file, $this->findFunctionTokenByName($file, 'target')));
  }

  public static function dataProviderIsTestClass(): array {
    return [
      'no class' => ['function target() {}', FALSE],
      'class after the function' => ['function target() {} class LoginTest {}', FALSE],
      'class name that ends with Test' => ['class LoginTest { function target() {} }', TRUE],
      'class name that ends with TestCase' => ['class LoginTestCase { function target() {} }', TRUE],
      'class name with Test in the middle' => ['class LoginTestHelper { function target() {} }', FALSE],
      'modifiers and an attribute' => ['#[Group(\'a\')] final class Login extends \PHPUnit\Framework\TestCase { function target() {} }', TRUE],
      'second class' => ['class LoginTest {} class Login extends Base { function target() {} }', FALSE],
      'second class with a qualified parent' => ['class Login {} class Logout extends \PHPUnit\Framework\TestCase { function target() {} }', TRUE],
      'class without a body' => ['class Login extends \PHPUnit\Framework\TestCase; function target() {}', FALSE],
      'function after a class' => ['class LoginTest {} function target() {}', FALSE],
      'function after a class with a qualified parent' => ['class Login extends \PHPUnit\Framework\TestCase {} function target() {}', FALSE],
      'trait after a class' => ['class LoginTest {} trait LoginTrait { function target() {} }', FALSE],
      'method after a nested class' => ['class LoginTest { function run() { class Login {} } function target() {} }', TRUE],
      'method of a nested class' => ['class LoginTest { function run() { class Login { function target() {} } } }', FALSE],
      'method of an anonymous class' => ['class LoginTest { function run() { new class { function target() {} }; } }', TRUE],
    ];
  }

}
