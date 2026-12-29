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

    $unchanged = static::unsafeRenames() + [
      'duplicate of a method' => 'class ATest { ' . $test . ' public function provideUser() {} public function DATAPROVIDERUSER() {} }',
      '2 providers with the same fix' => 'class ATest { ' . $test . ' /** @dataProvider getUser */ public function testB($b) {} public function provideUser() {} public function getUser() {} }',
      'call on another object' => 'class ATest { ' . $test . ' public function provideUser() {} public function f() { return (new self())->provideUser(); } }',
      'call by class name' => 'class ATest { ' . $test . ' public function provideUser() {} public function f() { return ATest::provideUser(); } }',
      'callable array' => 'class ATest { ' . $test . ' public function provideUser() {} public function f() { return [$this, \'provideUser\']; } }',
      'method named like the attribute' => 'class ATest { ' . $test . ' public function provideUser() {} public function f() { return $this->DataProvider(\'provideUser\'); } }',
      'call in a child class in the file' => 'class ATest { ' . $test . ' public function provideUser() {} } class BTest extends ATest { public function f() { return $this->provideUser(); } }',
      'attribute in a child class in the file' => 'class ATest { ' . $test . ' public function provideUser() {} } class BTest extends ATest { #[DataProvider(\'provideUser\')] public function testB($b) {} }',
      'attribute of a child class in the file' => 'class ATest { public static function provideUser() {} } class BTest extends ATest { #[DataProvider(\'provideUser\')] public function testUser($user) {} }',
      'parent call in a child class in the file' => 'class ATest { #[DataProvider(\'provideUser\')] public function testUser($user) {} public static function provideUser() {} } class BTest extends ATest { public static function provideUser() { return parent::provideUser(); } }',
      '2 providers with the same fix in related classes' => 'class ATest { #[DataProvider(\'getUser\')] public function testA($a) {} public static function getUser() {} } class BTest extends ATest { ' . $test . ' public static function provideUser() {} }',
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
      'attribute only' => [
        'class ATest { #[DataProvider(\'provideUser\')] public function testUser($user) {} public static function provideUser() {} }',
        'class ATest { #[DataProvider(\'dataProviderUser\')] public function testUser($user) {} public static function dataProviderUser() {} }',
      ],
      'attribute forms' => [
        'class ATest { #[DataProvider("provideUser")] public function testA($a) {} #[Attributes\DataProvider(\'provideUser\')] public function testB($b) {} #[\PHPUnit\Framework\Attributes\DataProvider(\'provideUser\')] public function testC($c) {} #[dataprovider(\'provideUser\')] public function testD($d) {} public static function provideUser() {} }',
        'class ATest { #[DataProvider("dataProviderUser")] public function testA($a) {} #[Attributes\DataProvider(\'dataProviderUser\')] public function testB($b) {} #[\PHPUnit\Framework\Attributes\DataProvider(\'dataProviderUser\')] public function testC($c) {} #[dataprovider(\'dataProviderUser\')] public function testD($d) {} public static function dataProviderUser() {} }',
      ],
      'attribute arguments' => [
        'class ATest { #[DataProvider(methodName: \'provideUser\')] public function testA($a) {} #[DataProvider(validateArgumentCount: FALSE, methodName: \'provideUser\',)] public function testB($b) {} #[DataProvider(\'provideUser\', FALSE)] public function testC($c) {} #[DataProvider(\'provideUser\',)] public function testD($d) {} public static function provideUser() {} }',
        'class ATest { #[DataProvider(methodName: \'dataProviderUser\')] public function testA($a) {} #[DataProvider(validateArgumentCount: FALSE, methodName: \'dataProviderUser\',)] public function testB($b) {} #[DataProvider(\'dataProviderUser\', FALSE)] public function testC($c) {} #[DataProvider(\'dataProviderUser\',)] public function testD($d) {} public static function dataProviderUser() {} }',
      ],
      'comments in an attribute' => [
        'class ATest { #[DataProvider /* A. */ (/** B. */ \'provideUser\' /* C. */)] public function testUser($user) {} public static function provideUser() {} }',
        'class ATest { #[DataProvider /* A. */ (/** B. */ \'dataProviderUser\' /* C. */)] public function testUser($user) {} public static function dataProviderUser() {} }',
      ],
      'several attributes in a group' => [
        'class ATest { #[Group(\'smoke\'), DataProvider(\'provideUser\'), DataProvider(\'provideAdmin\')] public function testUser($user) {} public static function provideUser() {} public static function provideAdmin() {} }',
        'class ATest { #[Group(\'smoke\'), DataProvider(\'dataProviderUser\'), DataProvider(\'dataProviderAdmin\')] public function testUser($user) {} public static function dataProviderUser() {} public static function dataProviderAdmin() {} }',
      ],
      'several providers of a test' => [
        "class ATest {\n#[DataProvider('provideUser')]\n#[DataProvider('dataProviderGuest')]\n#[DataProvider('provideAdmin')]\npublic function testUser(\$user) {}\npublic static function provideUser() {}\npublic static function provideAdmin() {}\npublic static function dataProviderGuest() {}\n}",
        "class ATest {\n#[DataProvider('dataProviderUser')]\n#[DataProvider('dataProviderGuest')]\n#[DataProvider('dataProviderAdmin')]\npublic function testUser(\$user) {}\npublic static function dataProviderUser() {}\npublic static function dataProviderAdmin() {}\npublic static function dataProviderGuest() {}\n}",
      ],
      'annotation and attribute of a test' => [
        'class ATest { /** @dataProvider provideUser */ #[DataProvider(\'provideUser\')] public function testUser($user) {} public static function provideUser() {} }',
        'class ATest { /** @dataProvider dataProviderUser */ #[DataProvider(\'dataProviderUser\')] public function testUser($user) {} public static function dataProviderUser() {} }',
      ],
      'names in another letter case' => [
        'class ATest { ' . $test . ' /** @dataProvider PROVIDEUSER */ public function testB($b) {} #[DataProvider(\'ProvideUser\')] public function testC($c) {} public function provideUser() {} }',
        'class ATest { ' . str_replace('provideUser', 'dataProviderUser', $test) . ' /** @dataProvider dataProviderUser */ public function testB($b) {} #[DataProvider(\'dataProviderUser\')] public function testC($c) {} public function dataProviderUser() {} }',
      ],
      'attributes in 2 classes' => [
        'class ATest { #[DataProvider(\'provideUser\')] public function testA($a) {} public static function provideUser() {} } class BTest { #[DataProvider(\'provideUser\')] public function testB($b) {} public static function provideUser() {} }',
        'class ATest { #[DataProvider(\'dataProviderUser\')] public function testA($a) {} public static function dataProviderUser() {} } class BTest { #[DataProvider(\'dataProviderUser\')] public function testB($b) {} public static function dataProviderUser() {} }',
      ],
      'docblock before the last docblock' => [
        'class ATest { /** @dataProvider provideUser */ ' . $test . ' public function provideUser() {} }',
        'class ATest { /** @dataProvider dataProviderUser */ ' . str_replace('provideUser', 'dataProviderUser', $test) . ' public function dataProviderUser() {} }',
      ],
      'other annotations' => [
        'class ATest { /** @dataProvider provideUserName */ public function testA($a) {} /** @see provideUser */ ' . $test . ' public function provideUser() {} public function dataProviderOther() {} }',
        'class ATest { /** @dataProvider provideUserName */ public function testA($a) {} /** @see provideUser */ ' . str_replace('provideUser', 'dataProviderUser', $test) . ' public function dataProviderUser() {} public function dataProviderOther() {} }',
      ],
      'comments in calls' => [
        'class ATest { ' . $test . ' public static function provideUser() {} public function f() { return [$this /* A. */ -> /* B. */ provideUser /* C. */ (), self:: /* D. */ provideUser()]; } }',
        'class ATest { ' . str_replace('provideUser', 'dataProviderUser', $test) . ' public static function dataProviderUser() {} public function f() { return [$this /* A. */ -> /* B. */ dataProviderUser /* C. */ (), self:: /* D. */ dataProviderUser()]; } }',
      ],
      'calls' => [
        'class ATest { ' . $test . ' public static function provideUser() {} public function f() { return [$this->provideUser(), self::provideUser(), static::provideUser(...), $this->provideUser]; } }',
        'class ATest { ' . str_replace('provideUser', 'dataProviderUser', $test) . ' public static function dataProviderUser() {} public function f() { return [$this->dataProviderUser(), self::dataProviderUser(), static::dataProviderUser(...), $this->provideUser]; } }',
      ],
      'letter case' => [
        "// phpcs:set DrevOps.TestingPractices.DataProviderPrefix prefix provider\nclass ATest { " . str_replace('provideUser', 'ProviderUser', $test) . ' public function ProviderUser() {} }',
        "// phpcs:set DrevOps.TestingPractices.DataProviderPrefix prefix provider\nclass ATest { " . str_replace('provideUser', 'providerUser', $test) . ' public function providerUser() {} }',
      ],
      'calls in strings of another method' => [
        'class ATest { ' . $test . ' public function provideUser() {} public function f($b) { return ["{$b->provideUserName()}", "A provideUser message: $b", \'provideUser: 1\', "xprovideUser", "ATest::xprovideUser"]; } }',
        'class ATest { ' . str_replace('provideUser', 'dataProviderUser', $test) . ' public function dataProviderUser() {} public function f($b) { return ["{$b->provideUserName()}", "A provideUser message: $b", \'provideUser: 1\', "xprovideUser", "ATest::xprovideUser"]; } }',
      ],
      'readable external attributes' => [
        'class ATest { ' . $test . ' #[DataProviderExternal(B::class, \'provideOther\')] public function testB($b) {} #[DataProviderExternal(className: B::class, methodName: \'provideOther\')] public function testC($c) {} #[DataProviderExternal(B::class, methodName: \'provideOther\')] public function testD($d) {} public function provideUser() {} }',
        'class ATest { ' . str_replace('provideUser', 'dataProviderUser', $test) . ' #[DataProviderExternal(B::class, \'provideOther\')] public function testB($b) {} #[DataProviderExternal(className: B::class, methodName: \'provideOther\')] public function testC($c) {} #[DataProviderExternal(B::class, methodName: \'provideOther\')] public function testD($d) {} public function dataProviderUser() {} }',
      ],
      'classes with the same parent' => [
        'abstract class Base extends TestCase {} class ATest extends Base { ' . $test . ' public function provideUser() {} } class BTest extends Base { ' . $test . ' public function provideUser() {} }',
        'abstract class Base extends TestCase {} class ATest extends Base { ' . str_replace('provideUser', 'dataProviderUser', $test) . ' public function dataProviderUser() {} } class BTest extends Base { ' . str_replace('provideUser', 'dataProviderUser', $test) . ' public function dataProviderUser() {} }',
      ],
      'classes with the same name in 2 namespaces' => [
        'namespace A; class ATest { ' . $test . ' public function provideUser() {} } namespace B; class BTest extends \C\ATest { public function provideUser() {} }',
        'namespace A; class ATest { ' . str_replace('provideUser', 'dataProviderUser', $test) . ' public function dataProviderUser() {} } namespace B; class BTest extends \C\ATest { public function provideUser() {} }',
      ],
      'method of an unrelated class' => [
        'class ATest { ' . $test . ' public function provideUser() {} } class B extends C { public function provideUser() {} }',
        'class ATest { ' . str_replace('provideUser', 'dataProviderUser', $test) . ' public function dataProviderUser() {} } class B extends C { public function provideUser() {} }',
      ],
    ];
  }

  /**
   * Data provider for classes with 1 provider that has no safe rename.
   *
   * @return array<string, array{string}>
   *   The code, where the only violation is the name 'provideUser'.
   */
  public static function dataProviderUnsafeRename(): array {
    return array_map(static fn(string $code): array => [$code], static::unsafeRenames());
  }

  /**
   * Classes where only the method 'provideUser' of 'ATest' is reported.
   *
   * @return array<string, string>
   *   The code keyed by description.
   */
  protected static function unsafeRenames(): array {
    $class = 'class ATest { #[DataProvider(\'provideUser\')] public function testUser($user) {} public static function provideUser() {}';

    return [
      'attribute and a method with the new name' => $class . ' public static function dataProviderUser() {} }',
      'attribute and a callable array' => $class . ' public function f() { return [$this, \'provideUser\']; } }',
      'attribute with a constant' => $class . ' #[DataProvider(Names::USER)] public function testB($b) {} }',
      'attribute with an expression' => $class . ' #[DataProvider(\'provide\' . \'User\')] public function testB($b) {} }',
      'attribute with a constant in a child class' => $class . ' } class BTest extends ATest { #[DataProvider(Names::USER)] public function testB($b) {} }',
      'attribute with an escape sequence' => $class . ' #[DataProvider("provide\x55ser")] public function testB($b) {} }',
      'attribute of another package' => $class . ' #[\Acme\DataProvider(\'provideUser\')] public function testB($b) {} }',
      'imported attribute with an alias' => $class . ' #[Provider(\'provideUser\')] public function testB($b) {} }',
      'imported attribute with an alias and a constant' => 'use PHPUnit\Framework\Attributes\DataProvider as Provider; ' . $class . ' #[Provider(Names::USER)] public function testB($b) {} }',
      'imported attribute with an alias in a group' => 'use PHPUnit\Framework\Attributes\{DataProvider /* A. */ as Provider}; ' . $class . ' #[Provider(Names::USER)] public function testB($b) {} }',
      'attribute of a property' => $class . ' #[DataProvider(\'provideUser\')] public $b; }',
      'external attribute of the class' => $class . ' #[DataProviderExternal(self::class, \'provideUser\')] public function testB($b) {} }',
      'external annotation of the class' => $class . ' /** @dataProvider ATest::provideUser */ public function testB($b) {} }',
      'annotation with parentheses' => $class . ' /** @dataProvider provideUser() */ public function testB($b) {} }',
      'annotation with a description' => $class . ' /** @dataProvider provideUser Users. */ public function testB($b) {} }',
      'annotation inside of a text' => $class . ' /** Uses @dataProvider provideUser */ public function testB($b) {} }',
      'external attribute of a class with the same method' => $class . ' } class B { public static function provideUser() {} #[DataProviderExternal(ATest::class, \'provideUser\')] public function testB($b) {} }',
      'external annotation of a class with the same method' => $class . ' } class B { public static function provideUser() {} /** @dataProvider ATest::provideUser */ public function testB($b) {} }',
      'external attribute with an expression' => $class . ' const PRE = \'provide\'; #[DataProviderExternal(self::class, self::PRE . \'User\')] public function testB($b) {} }',
      'external attribute with 2 strings' => $class . ' #[DataProviderExternal(self::class, \'provide\' . \'User\')] public function testB($b) {} }',
      'external attribute with named arguments' => $class . ' #[DataProviderExternal(methodName: Names::USER, className: self::class)] public function testB($b) {} }',
      'external attribute with an escape sequence' => $class . ' #[DataProviderExternal(self::class, "provide\x55ser")] public function testB($b) {} }',
      'external attribute with an alias' => 'use PHPUnit\Framework\Attributes\DataProviderExternal as External; ' . $class . ' #[External(self::class, Names::USER)] public function testB($b) {} }',
      'abstract method of a parent class' => str_replace('class ATest {', 'abstract class ATestCase { abstract public static function provideUser(); } class ATest extends ATestCase {', $class) . ' }',
      'abstract method of a parent class with the test' => 'abstract class ATest { #[DataProvider(\'provideUser\')] public function testUser($user) {} abstract public static function provideUser(); } class BTest extends ATest { public static function provideUser() {} }',
      'annotation and an abstract method' => 'abstract class ATest { /** @dataProvider provideUser */ public function testUser($user) {} abstract public static function provideUser(); } class BTest extends ATest { public static function provideUser() {} }',
      'method overridden in a child class' => $class . ' } class BTest extends ATest { public static function PROVIDEUSER() {} }',
      'annotation and a method overridden in a child class' => 'class ATest { /** @dataProvider provideUser */ public function testUser($user) {} public static function provideUser() {} } class BTest extends ATest { public static function provideUser() {} }',
      'method overridden in a class that is not a test' => $class . ' } class B extends ATest { public static function provideUser() {} }',
      'method overridden in a grandchild class' => $class . ' } class B extends ATest {} class C extends B { public static function provideUser() {} }',
      'method overridden in an anonymous class' => $class . ' public function f() { return new class(1) extends ATest { public static function provideUser() {} }; } }',
      'provider of a used trait' => 'trait T { #[DataProvider(\'provideUser\')] public function testB($b) {} public static function provideUser() {} } ' . str_replace('class ATest {', 'class ATest { use T;', $class) . ' }',
      'provider of a parent class that is not a test' => 'abstract class B extends Root { #[DataProvider(\'provideUser\')] public function testB($b) {} public static function provideUser() {} } ' . str_replace('class ATest', 'class ATest extends B', $class) . ' }',
      'annotation and a provider of a used trait' => 'trait T { /** @dataProvider provideUser */ public function testB($b) {} public static function provideUser() {} } class ATest { use T; /** @dataProvider provideUser */ public function testUser($user) {} public static function provideUser() {} }',
      'method of a trait used by a parent class' => 'trait T { public static function provideUser() {} } class B { use T; } ' . str_replace('class ATest', 'class ATest extends B', $class) . ' }',
      'method of an implemented interface' => 'interface I { public static function provideUser(); } ' . str_replace('class ATest', 'class ATest implements I', $class) . ' }',
      'method of an extended interface' => 'interface I { public static function provideUser(); } interface J extends I {} ' . str_replace('class ATest', 'class ATest implements J', $class) . ' }',
      'method of an interface of a child class' => 'interface I { public static function provideUser(); } ' . $class . ' } class B extends ATest implements I {}',
      'method of a trait of a child class' => 'trait T { public static function provideUser() {} } ' . $class . ' } class B extends ATest { use T; }',
      'parent class in a namespace with an import' => 'namespace A { class Base { public static function provideUser() {} } } namespace B { use A\Base as Alias; ' . str_replace('class ATest', 'class ATest extends alias', $class) . ' } }',
      'new name in a parent class' => 'class B { public static function dataProviderUser() {} } ' . str_replace('class ATest', 'class ATest extends B', $class) . ' }',
      'annotation and the new name in a parent class' => 'class B { public static function dataProviderUser() {} } class ATest extends B { /** @dataProvider provideUser */ public function testUser($user) {} public static function provideUser() {} }',
      'new name in a child class' => $class . ' } class B extends ATest { public static function DATAPROVIDERUSER() {} }',
      'new name in a used trait' => 'trait T { public static function dataProviderUser() {} } ' . str_replace('class ATest {', 'class ATest { use T;', $class) . ' }',
      'new name as an alias of a trait method' => str_replace('class ATest {', 'class ATest { use T { foo as dataProviderUser; }', $class) . ' }',
      'old name as an alias with a visibility' => $class . ' } class B extends ATest { use T { foo as protected provideUser; } }',
      'old name in a trait adaptation' => $class . ' } class B extends ATest { use T, U { T::provideUser insteadof U; } }',
      'call in an interpolated string' => $class . ' public function f() { return "{$this->provideUser()[0][0]}"; } }',
      'annotation and a call in an interpolated string' => 'class ATest { /** @dataProvider provideUser */ public function testUser($user) {} public static function provideUser() {} public function f() { return "{$this->provideUser()[0][0]}"; } }',
      'nullsafe call in an interpolated string' => $class . ' public function f($a) { return "{$a?->PROVIDEUSER()}"; } }',
      'call in a heredoc' => $class . " public function f() { return <<<A\nText {\$this->provideUser()}.\nA; } }",
      'callable array with a heredoc' => $class . " public function f() { return [\$this, <<<A\nprovideUser\nA]; } }",
      'callable array with an indented nowdoc' => $class . " public function f() { return [\$this, <<<'A'\n  provideUser\n  A]; } }",
      'call on a property named self' => $class . ' public function f() { return $this->self->provideUser(); } }',
      'nullsafe call on a property named static' => $class . ' public function f() { return $this?->static /* A. */ ?->provideUser(); } }',
      'call on a constant named self' => $class . ' public function f() { return B::SELF->provideUser(); } }',
      'callable in a string' => $class . ' public function f() { return call_user_func("ATest::provideUser"); } }',
      'callable in a string with single quotes' => $class . " public function f() { return call_user_func('self::provideUser'); } }",
      'callable in a nowdoc' => $class . " public function f() { return <<<'A'\nATest::provideUser\nA; } }",
      'call in a string outside of the class' => $class . ' } $a = "ATest::provideUser";',
      'call in a string of an unrelated class' => $class . ' } class B { public static function provideUser() { return call_user_func("ATest::provideUser"); } }',
      'call by class name in a class with the same method' => $class . ' } class B { public static function provideUser() { return ATest::provideUser(); } }',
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
   * Tests that providers named in attributes and annotations are detected.
   */
  public function testProviderFormsAreDetected(): void {
    $expected = [];

    foreach (['Annotation', 'Attribute', 'Both', 'Qualified', 'FullyQualified', 'Named', 'First', 'Second'] as $name) {
      $expected[] = [
        'message' => sprintf('Data provider method "provide%s" should start with prefix "dataProvider", suggested name: "dataProvider%s"', $name, $name),
        'source' => 'DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix',
        'fixable' => TRUE,
      ];
    }

    $this->runPhpcs(static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderPrefixForms.php', $expected);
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
