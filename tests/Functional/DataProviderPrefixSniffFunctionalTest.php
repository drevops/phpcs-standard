<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional integration test for DataProviderPrefixSniff.
 *
 * This tests the sniff by actually running phpcs as an external command,
 * which is the most reliable way to test PHPCS sniffs.
 */
#[CoversNothing]
class DataProviderPrefixSniffFunctionalTest extends FunctionalTestCase {

  /**
   * {@inheritdoc}
   */
  protected string $sniffSource = 'DrevOps.TestingPractices.DataProviderPrefix';

  #[Group('smoke')]
  public function testSmoke(): void {
    $this->runPhpcs(static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderValid.php');
  }

  /**
   * Tests that valid data provider names pass without errors.
   */
  public function testValidDataProviderNamesPass(): void {
    $this->runPhpcs(
      static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderValid.php',
      []
    );
  }

  /**
   * Tests that invalid data provider names are detected.
   */
  public function testInvalidDataProviderNamesAreDetected(): void {
    $this->runPhpcs(
      static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderInvalid.php',
      [
        [
          'message' => 'Data provider method "providerInvalidCases" should start with prefix "dataProvider", suggested name: "dataProviderInvalidCases"',
          'source' => 'DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix',
          'fixable' => TRUE,
        ],
        [
          'message' => 'Data provider method "casesForAnotherTest" should start with prefix "dataProvider", suggested name: "dataProviderCasesForAnotherTest"',
          'source' => 'DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix',
          'fixable' => TRUE,
        ],
        [
          'message' => 'Data provider method "provideDataForTest" should start with prefix "dataProvider", suggested name: "dataProviderDataForTest"',
          'source' => 'DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix',
          'fixable' => TRUE,
        ],
        [
          'message' => 'Data provider method "getTestData" should start with prefix "dataProvider", suggested name: "dataProviderTestData"',
          'source' => 'DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix',
          'fixable' => TRUE,
        ],
        [
          'message' => 'Data provider method "sharedProvider" should start with prefix "dataProvider", suggested name: "dataProviderSharedProvider"',
          'source' => 'DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix',
          'fixable' => TRUE,
        ],
      ]
    );
  }

  /**
   * Tests that phpcbf renames every reference to a provider, or none of them.
   *
   * @param string $code
   *   The code to fix.
   * @param string $expected
   *   The fixed code.
   */
  #[DataProvider('dataProviderRename')]
  public function testRename(string $code, string $expected): void {
    $file = static::$tmp . DIRECTORY_SEPARATOR . 'rename.php';
    file_put_contents($file, "<?php\n" . $code . "\n");

    $this->assertSame("<?php\n" . $expected . "\n", $this->runPhpcbf($file, $this->sniffSource));
  }

  public static function dataProviderRename(): array {
    $test = '/** @dataProvider provideUser */ public function testUser($user) {}';

    $unchanged = [
      'duplicate of a method' => 'class ATest { ' . $test . ' public function provideUser() {} public function DATAPROVIDERUSER() {} }',
      '2 providers with the same fix' => 'class ATest { ' . $test . ' /** @dataProvider getUser */ public function testB($b) {} public function provideUser() {} public function getUser() {} }',
      'call on another object' => 'class ATest { ' . $test . ' public function provideUser() {} public function f() { return (new self())->provideUser(); } }',
      'call by class name' => 'class ATest { ' . $test . ' public function provideUser() {} public function f() { return ATest::provideUser(); } }',
      'callable array' => 'class ATest { ' . $test . ' public function provideUser() {} public function f() { return [$this, \'provideUser\']; } }',
      'method named like the attribute' => 'class ATest { ' . $test . ' public function provideUser() {} public function f() { return $this->DataProvider(\'provideUser\'); } }',
      'call in a child class in the file' => 'class ATest { ' . $test . ' public function provideUser() {} } class BTest extends ATest { public function f() { return $this->provideUser(); } }',
      'attribute in a child class in the file' => 'class ATest { ' . $test . ' public function provideUser() {} } class BTest extends ATest { #[DataProvider(\'provideUser\')] public function testB($b) {} }',
      'function after the class' => 'class ATest { ' . $test . ' } function provideUser() {}',
      'provider of a parent class in the file' => 'class ATest { public function provideUser() {} } class BTest extends ATest { ' . $test . ' }',
      'provider used by a child class in the file' => 'class ATest { ' . $test . ' public function provideUser() {} } class BTest extends ATest { ' . $test . ' }',
    ];

    $data = array_map(static fn(string $code): array => [$code, $code], $unchanged);

    return $data + [
      'annotations' => [
        'class ATest { ' . $test . ' ' . str_replace('testUser', 'testOther', $test) . ' public function provideUser() {} }',
        'class ATest { ' . str_replace('provideUser', 'dataProviderUser', $test . ' ' . str_replace('testUser', 'testOther', $test)) . ' public function dataProviderUser() {} }',
      ],
      'attributes' => [
        'class ATest { ' . $test . ' #[DataProvider(\'provideUser\')] public function testB($b) {} #[\PHPUnit\Framework\Attributes\DataProvider("provideUser")] public function testC($c) {} public function provideUser() {} }',
        'class ATest { ' . str_replace('provideUser', 'dataProviderUser', $test) . ' #[DataProvider(\'dataProviderUser\')] public function testB($b) {} #[\PHPUnit\Framework\Attributes\DataProvider("dataProviderUser")] public function testC($c) {} public function dataProviderUser() {} }',
      ],
      'calls' => [
        'class ATest { ' . $test . ' public static function provideUser() {} public function f() { return [$this->provideUser(), self::provideUser(), static::provideUser(...), $this->provideUser]; } }',
        'class ATest { ' . str_replace('provideUser', 'dataProviderUser', $test) . ' public static function dataProviderUser() {} public function f() { return [$this->dataProviderUser(), self::dataProviderUser(), static::dataProviderUser(...), $this->provideUser]; } }',
      ],
      'letter case' => [
        "// phpcs:set DrevOps.TestingPractices.DataProviderPrefix prefix provider\nclass ATest { " . str_replace('provideUser', 'ProviderUser', $test) . ' public function ProviderUser() {} }',
        "// phpcs:set DrevOps.TestingPractices.DataProviderPrefix prefix provider\nclass ATest { " . str_replace('provideUser', 'providerUser', $test) . ' public function providerUser() {} }',
      ],
      'method of an unrelated class' => [
        'class ATest { ' . $test . ' public function provideUser() {} } class B extends C { public function provideUser() {} }',
        'class ATest { ' . str_replace('provideUser', 'dataProviderUser', $test) . ' public function dataProviderUser() {} } class B extends C { public function provideUser() {} }',
      ],
    ];
  }

  /**
   * Tests that a provider without a safe rename is reported as not fixable.
   */
  public function testUnsafeRenameIsReported(): void {
    $file = static::$tmp . DIRECTORY_SEPARATOR . 'rename.php';
    file_put_contents($file, "<?php\nclass ATest {\n  /**\n   * @dataProvider provideUser\n   */\n  public function testUser() {}\n  public function provideUser() {}\n  public function dataProviderUser() {}\n}\n");

    $this->runPhpcs($file, [
      [
        'message' => 'Data provider method "provideUser" should start with prefix "dataProvider", suggested name: "dataProviderUser"',
        'source' => 'DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix',
        'fixable' => FALSE,
      ],
    ]);
  }

  /**
   * Tests that a class with a qualified parent name is checked.
   */
  public function testQualifiedParentName(): void {
    $this->runPhpcs(
      static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderQualifiedParent.php',
      [
        [
          'message' => 'Data provider method "providerLoginOther" should start with prefix "dataProvider", suggested name: "dataProviderLoginOther"',
          'source' => 'DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix',
          'fixable' => TRUE,
        ],
        [
          'message' => 'Data provider method "providerLogoutOther" should start with prefix "dataProvider", suggested name: "dataProviderLogoutOther"',
          'source' => 'DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix',
          'fixable' => TRUE,
        ],
      ]
    );
  }

}
