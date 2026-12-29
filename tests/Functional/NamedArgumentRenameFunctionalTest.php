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
      'callables that build an unpacked array' => [
        'class A { public function process($orderId) { return [$orderId]; } public function run() { echo implode(",", array_merge(...array_map([$this, "process"], [1, 2]), ...array_map($this->process(...), [3]), ...array_map(fn($itemId) => [$itemId], [4]))); } } (new A())->run();',
        '1,2,3,4',
      ],
      'unpacked array for a class of another file' => ['class A { public function __construct($orderId) { echo $orderId; } } new A(1); $a = [[1, 2]]; echo count(new ArrayObject(...$a));', '12'],
      'comment after the operator before the name of a function' => [
        "function process(\$orderId) { echo \$orderId; } class A { public function process(...\$a) { echo \$a['orderId']; } } process(1); \$a = new A(); \$a-> // phpcs:ignore A.B.C\nprocess(orderId: 2);",
        '12',
      ],
      'comment after the operator before the name of a method' => [
        "class A { public function process(\$orderId) { echo \$orderId; } public function run() { \$this->\n// phpcs:ignore A.B.C\nprocess(orderId: 1); } } (new A())->run();",
        '1',
      ],
      'new in the text of a string' => ['class A { public function __construct(public $id, $orderId) { echo "new {$this->show($this->show($orderId))}"; } public function show($id) { return $id; } } new A(1, 2);', 'new 2'],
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
      'method that a trait of a child class overrides' => [
        'class A { public function process($orderId) { echo "A$orderId"; } public function run() { $this->process(orderId: 1); } } trait T { public function process($id = 0, ...$a) { echo "T" . $a["orderId"]; } } class B extends A { use T; } (new B())->run();',
        'T1',
      ],
      'static method that a trait of a child class overrides' => [
        'class A { public static function process($orderId) {} public static function run() { static::process(orderId: 1); } } trait T { public static function process($id = 0, ...$a) { echo "T" . $a["orderId"]; } } class B extends A { use T; } B::run();',
        'T1',
      ],
      'constructor that a trait of a child class overrides' => [
        'class A { public function __construct($orderId) {} public static function run() { new static(orderId: 1); } } trait T { public function __construct($id = 0, ...$a) { echo "T" . $a["orderId"]; } } class B extends A { use T; } B::run();',
        'T1',
      ],
      'method that a trait of a trait overrides' => [
        'class A { public function process($orderId) {} public function run() { $this->process(orderId: 1); } } trait T { public function process($id = 0, ...$a) { echo "T" . $a["orderId"]; } } trait U { use T; } class B extends A { use U; } (new B())->run();',
        'T1',
      ],
      'method of a trait that insteadof replaces' => [
        'trait T { public function process($orderId) {} public function run() { $this->process(orderId: 1); self::process(orderId: 2); } } trait U { public function process($id = 0, ...$a) { echo "U" . $a["orderId"]; } } class A { use T, U { U::process insteadof T; } } (new A())->run();',
        'U1U2',
      ],
      'unpacked properties' => ['class A { public $orderId = 1; public function __construct($orderId = 0) { echo $orderId; } public function run() { new static(...get_object_vars($this)); } } (new A())->run();', '01'],
      'unpacked array after a comment' => ["function process(\$orderId) { echo \$orderId; } \$a = ['orderId' => 1]; process(\n// phpcs:ignore A.B.C\n...\$a);", '1'],
      'unpacked array after a doc comment in an array' => ['function process($orderId) { echo $orderId; } $a = ["orderId" => 1]; process(...[/** @var int[] $a */ ...$a]);', '1'],
      'unpacked object' => ['function process($orderId) { echo $orderId; } $a = new stdClass(); $a->orderId = 1; process(...(array) $a);', '1'],
      'unpacked properties of an iterated object' => [
        'class A { public $orderId = 1; public function __construct($orderId = 0) { echo $orderId; } public function run() { $a = []; foreach ($this as $k => $v) { $a[$k] = $v; } new self(...$a); } } (new A())->run();',
        '01',
      ],
      'unpacked class properties' => ['class A { public $orderId = 1; } function process($orderId) { echo $orderId; } process(...get_class_vars("A"));', '1'],
      'unpacked enum cases' => ['enum A: int { case orderId = 1; } function process($orderId) { echo $orderId; } process(...array_column(A::cases(), "value", "name"));', '1'],
      'unpacked key from a heredoc' => ["function process(\$orderId) { echo \$orderId; } \$a = <<<X\norderId\nX;\nprocess(...[\$a => 1]);", '1'],
      'unpacked JSON' => ['function process($orderId) { echo $orderId; } process(...json_decode("{\"orderId\":1}", TRUE));', '1'],
      'unpacked query string' => ['function process($orderId) { echo $orderId; } parse_str("orderId=1", $a); process(...$a);', '1'],
      'unpacked keys from explode()' => ['function process($orderId) { echo $orderId; } process(...array_combine(explode(",", "orderId"), [1]));', '1'],
      'unpacked properties for an unknown function' => ['function process($orderId) { echo $orderId; } $a = new stdClass(); $a->orderId = 1; $b = "process"; $b(...(array) $a);', '1'],
      'unpacked array in a string' => ['class A { public function process($orderId) { return $orderId; } public function run() { $a = ["orderId" => 1]; echo "{$this->process(...$a)}"; } } (new A())->run();', '1'],
      'comment in a string' => ['class A { public function process($orderId) { return $orderId; } public function run() { echo "{$this->process(/* a */ orderId /* b */ : 1)}"; } } (new A())->run();', '1'],
      'line break in a string' => ["class A { public function process(\$orderId) { return \$orderId; } public function run() { echo \"{\$this->process(orderId\n: 1)}\"; } } (new A())->run();", '1'],
      'match in a string' => ['class A { public function process($orderId, $b = 0) { return $orderId; } public function run() { echo "{$this->process(b: match(TRUE) { default => 1 }, orderId: 1)}"; } } (new A())->run();', '1'],
      'new name in a string' => ['class A { public function process($orderId, ...$a) { return $orderId . $a["order_id"]; } public function run() { echo "{$this->process(1, order_id: 2)}"; } } (new A())->run();', '12'],
      'call_user_func() with an alias' => ['use function call_user_func as run; function process($orderId) { echo $orderId; } $a = "process"; run($a, orderId: 1);', '1'],
      'call_user_func_array() with an alias' => ['use function call_user_func_array as run; function process($orderId) { echo $orderId; } run("process", ["orderId" => 1]);', '1'],
      'call_user_func_array() in a variable' => ['function process($orderId) { echo $orderId; } $a = "call_user_func_array"; $a("process", ["orderId" => 1]);', '1'],
      'reflection method called on this' => ['class A extends ReflectionFunction { public function run() { $this->invoke(orderId: 1); $this->invokeArgs(["orderId" => 2]); } } function process($orderId) { echo $orderId; } (new A("process"))->run();', '12'],
      'reflection method called on parent' => ['class B extends ReflectionClass { public function run() { parent::newInstance(orderId: 1); } } class A { public function __construct($orderId) { echo $orderId; } } (new B("A"))->run();', '1'],
      'private method called in a nested function' => [
        'class A { private static function process($orderId) {} public static function run() { function nested() { A::process(orderId: 1); } nested(); } public static function __callStatic($name, $a) { echo $name . $a["orderId"]; } } A::run();',
        'process1',
      ],
      'method that a child of a class alias overrides' => [
        'class A { public function process($orderId) {} public function run() { $this->process(orderId: 1); } } class_alias("A", "C"); if (TRUE) { class B extends C { public function process($id = 0, ...$a) { echo $a["orderId"]; } } } (new B())->run();',
        '1',
      ],
      'attribute arguments read by name' => [
        '#[Attribute] class A { public function __construct($orderId) {} } #[A(orderId: 1)] function process() {} echo (new ReflectionFunction("process"))->getAttributes()[0]->getArguments()["orderId"];',
        '1',
      ],
      'call in eval()' => ['function process($orderId) { echo $orderId; } eval("process(orderId: 1);");', '1'],
      'method of a trait that a user of its alias overrides' => [
        'trait T { public function process($orderId) {} public function run() { $this->process(orderId: 1); } } class_alias("T", "U"); if (TRUE) { class A { use U; public function process($id = 0, ...$a) { echo $a["orderId"]; } } } (new A())->run();',
        '1',
      ],
      'unpacked array with a closure in a nested call' => ['function run($a, ...$b) { $a(...$b); } run(...array_merge([function ($orderId) { echo $orderId; }], ["orderId" => 1]));', '1'],
      'closure in a nested call passed with its argument' => ['function wrap($a) { return $a; } function run($a, ...$b) { $a(...$b); } run(wrap(function ($orderId) { echo $orderId; }), orderId: 1);', '1'],
      'unpacked array for an alias of a class' => ['class A { public function __construct($orderId) { echo $orderId; } } class_alias("A", "B"); new B(...["orderId" => 1]);', '1'],
      'constructor after a quoted brace in a string' => [
        'class A { public function __construct($orderId = 0) { echo $orderId; } public function show(...$a) { return ""; } public function run() { $a = ["orderId" => 1]; echo "{$this->show(\'}\', new A(...$a))}"; } } (new A())->run();',
        '01',
      ],
      'attribute arguments read by name in lowercase' => [
        '#[Attribute] class A { public function __construct($orderId) {} } #[A(orderId: 1)] function process() {} echo (new ReflectionFunction("process"))->getAttributes()[0]->getarguments()["orderId"];',
        '1',
      ],
      'method of a trait that a user of its uppercase alias overrides' => [
        'trait T { public function process($orderId) {} public function run() { $this->process(orderId: 1); } } CLASS_ALIAS("T", "U"); if (TRUE) { class A { use U; public function process($id = 0, ...$a) { echo $a["orderId"]; } } } (new A())->run();',
        '1',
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
