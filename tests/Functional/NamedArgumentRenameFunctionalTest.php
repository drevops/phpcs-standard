<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Functional test for named arguments in files fixed by phpcbf.
 */
#[CoversNothing]
class NamedArgumentRenameFunctionalTest extends FunctionalTestCase {

  /**
   * Test that a file gives the same output before and after phpcbf.
   *
   * @param string $code
   *   The code to run, fix and run again.
   * @param string $output
   *   The output of the code.
   */
  #[DataProvider('dataProviderFixedFileRuns')]
  public function testFixedFileRuns(string $code, string $output): void {
    $file = static::$tmp . DIRECTORY_SEPARATOR . 'named_arguments.php';
    file_put_contents($file, "<?php\n" . $code . "\n");
    $this->assertSame($output, $this->runPhp($file), 'The original file should run');

    $fixed_code = $this->runPhpcbf($file, 'DrevOps.NamingConventions.ParameterNaming');
    $this->assertStringContainsString('$order_id', $fixed_code, 'The parameter should be renamed');

    file_put_contents($file, $fixed_code);
    $this->assertSame($output, $this->runPhp($file), 'The fixed file should give the same output');
  }

  public static function dataProviderFixedFileRuns(): array {
    return [
      'function' => ['function process($orderId) { echo $orderId; } process(orderId: 1);', '1'],
      'method called on this' => ['class A { public function process($orderId) { echo $orderId; } public function run() { $this->process(orderId: 1); } } (new A())->run();', '1'],
      'method called on self' => ['class A { public static function process($orderId) { echo $orderId; } public static function run() { self::process(orderId: 1); } } A::run();', '1'],
      'method called on static' => ['class A { public static function process($orderId) { echo $orderId; } public static function run() { static::process(orderId: 1); } } A::run();', '1'],
      'method called on a class name' => ['class A { public static function process($orderId) { echo $orderId; } } A::process(orderId: 1);', '1'],
      'constructor' => ['class A { public function __construct($orderId) { echo $orderId; } } new A(orderId: 1);', '1'],
      'constructor called on self, static and a parent class' => [
        'class A { public function __construct($orderId) { echo $orderId; if ($orderId < 3) { new static(orderId: $orderId + 1); } } } class B extends A { public static function run() { new self(orderId: 3); new parent(orderId: 3); } } new A(orderId: 1); B::run();',
        '12333',
      ],
      'constructor of an anonymous class' => ['new class(orderId: 1) { public function __construct($orderId) { echo $orderId; } };', '1'],
      'attribute' => [
        '#[Attribute] class Route { public function __construct($orderId) { echo $orderId; } } #[Route(orderId: 1)] function a() {} (new ReflectionFunction("a"))->getAttributes()[0]->newInstance();',
        '1',
      ],
      'method called with the nullsafe operator' => ['class A { public function process($orderId) { echo $orderId; } public function run() { $this?->process(orderId: 1); } } (new A())->run();', '1'],
      'inherited method' => [
        'class A { public function process($orderId) { echo $orderId; } } class B extends A { public function run() { $this->process(orderId: 1); parent::process(orderId: 2); } } (new B())->run();',
        '12',
      ],
      'overridden method with the same parameter name' => [
        'class A { public static function process($orderId) { echo $orderId; } } class B extends A { public static function process($orderId) { parent::process(orderId: $orderId); } } B::process(orderId: 1);',
        '1',
      ],
      'imported function' => ['namespace A { function process($orderId) { echo $orderId; } } namespace B { use function A\process; use A as C; PROCESS(orderId: 1); \A\process(orderId: 2); C\process(orderId: 3); }', '123'],
      'argument of another function' => ['function process($orderId) { echo $orderId; } function show(...$a) { echo $a["orderId"]; } process(orderId: 1); show(orderId: 2);', '12'],
      'argument that __call() collects' => [
        'class A { public function process($orderId) { echo $orderId; } public function __call($name, $a) { echo $name . $a["orderId"]; } } $a = new A(); $a->process(1); $a->run(orderId: 2);',
        '1run2',
      ],
      'variadic parameter' => ['function process($order_id, ...$itemIds) { echo $order_id . $itemIds["itemIds"]; } process(1, itemIds: 2);', '12'],
      'several parameters and nested calls' => ['function process($orderId, $itemId) { return $orderId . $itemId; } echo process(itemId: process(orderId: 1, itemId: 2), orderId: 3);', '312'],
    ];
  }

  /**
   * Test that phpcbf keeps a file with a call that it cannot resolve.
   *
   * @param string $code
   *   The code to run and to fix.
   * @param string $output
   *   The output of the code.
   */
  #[DataProvider('dataProviderUnresolvedCallIsReported')]
  public function testUnresolvedCallIsReported(string $code, string $output): void {
    $file = static::$tmp . DIRECTORY_SEPARATOR . 'named_arguments.php';
    file_put_contents($file, "<?php\n" . $code . "\n");
    $this->assertSame($output, $this->runPhp($file), 'The file should run');

    $this->assertSame("<?php\n" . $code . "\n", $this->runPhpcbf($file, 'DrevOps.NamingConventions.ParameterNaming'));
    $this->runPhpcs($file, [
      [
        'message' => 'Variable "$orderId" is not in snakeCase format; try "$order_id"',
        'source' => 'DrevOps.NamingConventions.ParameterNaming.NotSnakeCase',
        'fixable' => FALSE,
      ],
    ]);
  }

  public static function dataProviderUnresolvedCallIsReported(): array {
    return [
      'method called on another object' => ['class A { public function process($orderId) { echo $orderId; } } $a = new A(); $a->process(orderId: 1);', '1'],
      'method that a child class overrides' => [
        'class A { public function process($orderId) {} public function run() { $this->process(orderId: 1); } } class B extends A { public function process($id = 2, ...$rest) { echo $id . $rest["orderId"]; } } (new B())->run();',
        '21',
      ],
      'closure called through a variable' => ['$a = function ($orderId) { echo $orderId; }; $a(orderId: 1);', '1'],
      'call_user_func()' => ['function process($orderId) { echo $orderId; } call_user_func("process", orderId: 1);', '1'],
      'unpacked array' => ['function process($orderId) { echo $orderId; } process(...["orderId" => 1]);', '1'],
      'arguments collected and passed on' => ['function process($orderId) { echo $orderId; } function run(...$a) { process(...$a); } run(orderId: 1);', '1'],
      'collected argument that has the new name' => ['function process($orderId, ...$rest) { echo $orderId . $rest["order_id"]; } process(1, order_id: 2);', '12'],
      'private method that __callStatic() handles' => [
        'class A { private static function process($orderId) {} public static function __callStatic($name, $a) { echo $name . $a["orderId"]; } } A::process(orderId: 1);',
        'process1',
      ],
      'global function called in a namespace' => ['namespace { function process($orderId) { echo $orderId; } } namespace A { process(orderId: 1); }', '1'],
      'call in a string' => ['class A { public function process($orderId) { return $orderId; } public function run() { echo "{$this->process(orderId: 1)}"; } } (new A())->run();', '1'],
    ];
  }

  /**
   * Run a PHP file in a separate process and return its output.
   *
   * @param string $file_path
   *   The path to the file.
   *
   * @return string
   *   The standard output.
   */
  protected function runPhp(string $file_path): string {
    $process = $this->processRun('php', ['-d', 'display_errors=stderr', $file_path]);
    $this->assertProcessSuccessful();

    return $process->getOutput();
  }

}
