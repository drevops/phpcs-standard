<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Unit;

use DrevOps\Helpers\NamedArgumentFinder;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for NamedArgumentFinder.
 */
#[CoversClass(NamedArgumentFinder::class)]
class NamedArgumentFinderTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function setUp(): void {
    parent::setUp();
    $this->config->sniffs = ['DrevOps.NamingConventions.ParameterNaming'];
    $this->ruleset = new Ruleset($this->config);
  }

  /**
   * Test that the fixer renames the named arguments that reach a parameter.
   *
   * @param string $code
   *   The code to fix.
   * @param string $expected
   *   The fixed code.
   */
  #[DataProvider('dataProviderRename')]
  public function testRename(string $code, string $expected): void {
    $this->assertSame('<?php ' . $expected, $this->fixCode('<?php ' . $code));
  }

  public static function dataProviderRename(): array {
    return [
      // Functions.
      'function' => ['function f($orderId) {} f(orderId: 1);', 'function f($order_id) {} f(order_id: 1);'],
      'function in another letter case' => ['function f($orderId) {} F(orderId: 1);', 'function f($order_id) {} F(order_id: 1);'],
      'function called before its declaration' => ['f(orderId: 1); function f($orderId) {}', 'f(order_id: 1); function f($order_id) {}'],
      'function that returns a reference' => ['function &f($orderId) {} f(orderId: 1);', 'function &f($order_id) {} f(order_id: 1);'],
      'argument name in another letter case' => ['function f($orderId) {} f(orderID: 1);', 'function f($order_id) {} f(orderID: 1);'],
      'short name in a namespace' => ['namespace A; function f($orderId) {} f(orderId: 1);', 'namespace A; function f($order_id) {} f(order_id: 1);'],
      'relative name' => ['namespace A; function f($orderId) {} namespace\f(orderId: 1);', 'namespace A; function f($order_id) {} namespace\f(order_id: 1);'],
      'fully qualified name' => ['namespace A; function f($orderId) {} \A\f(orderId: 1);', 'namespace A; function f($order_id) {} \A\f(order_id: 1);'],
      'qualified name' => ['namespace A\B { function f($orderId) {} } namespace A { B\f(orderId: 1); }', 'namespace A\B { function f($order_id) {} } namespace A { B\f(order_id: 1); }'],
      'qualified name through an imported namespace' => [
        'namespace A\B { function f($orderId) {} } namespace C { use A\B as D; D\f(orderId: 1); }',
        'namespace A\B { function f($order_id) {} } namespace C { use A\B as D; D\f(order_id: 1); }',
      ],
      'imported function' => ['namespace A { function f($orderId) {} } namespace B { use function A\f; F(orderId: 1); }', 'namespace A { function f($order_id) {} } namespace B { use function A\f; F(order_id: 1); }'],
      'imported function with an alias' => ['namespace A { function f($orderId) {} } namespace B { use function A\{f as g}; g(orderId: 1); }', 'namespace A { function f($order_id) {} } namespace B { use function A\{f as g}; g(order_id: 1); }'],
      'function in another namespace' => ['namespace A; function f($orderId) {} \f(orderId: 1); B\f(orderId: 1);', 'namespace A; function f($order_id) {} \f(orderId: 1); B\f(orderId: 1);'],
      'import hides the function' => ['namespace A; use function B\f; f(orderId: 1); namespace C; function f($orderId) {}', 'namespace A; use function B\f; f(orderId: 1); namespace C; function f($order_id) {}'],
      'global function hidden by a function in the namespace' => [
        'namespace { function f($orderId) {} } namespace A { function f($id) {} f(orderId: 1); }',
        'namespace { function f($order_id) {} } namespace A { function f($id) {} f(orderId: 1); }',
      ],
      'argument of another function' => ['function f($orderId) {} g(orderId: 1);', 'function f($order_id) {} g(orderId: 1);'],
      'argument of a method with the name of the function' => ['function f($orderId) {} $a->f(orderId: 1); A::f(orderId: 1);', 'function f($order_id) {} $a->f(orderId: 1); A::f(orderId: 1);'],
      'several parameters' => ['function f($orderId, $itemId) {} f(itemId: 1, orderId: 2);', 'function f($order_id, $item_id) {} f(item_id: 1, order_id: 2);'],
      'nested calls' => ['function f($orderId) {} f(orderId: f(orderId: g(orderId: 1)));', 'function f($order_id) {} f(order_id: f(order_id: g(orderId: 1)));'],
      'variable passed under its own name' => ['function f($orderId) { f(orderId: $orderId); }', 'function f($order_id) { f(order_id: $order_id); }'],
      'comment before the argument' => ['function f($orderId) {} f(/** The $orderId. */ orderId: 1);', 'function f($order_id) {} f(/** The $orderId. */ order_id: 1);'],

      // Methods.
      'method called on this' => ['class A { function f($orderId) { $this->f(orderId: 1); $this?->F(orderId: 1); } }', 'class A { function f($order_id) { $this->f(order_id: 1); $this?->F(order_id: 1); } }'],
      'method called on this in a class in a closure' => [
        '$a = function () { return new class { function f($orderId) { $this->f(orderId: 1); } }; };',
        '$a = function () { return new class { function f($order_id) { $this->f(order_id: 1); } }; };',
      ],
      'method called on this next to a closure' => [
        'class A { function f($orderId) { $a = fn() => 1; $b = function () {}; $this->f(orderId: 1); } }',
        'class A { function f($order_id) { $a = fn() => 1; $b = function () {}; $this->f(order_id: 1); } }',
      ],
      'public method called on the class name in a closure' => [
        'class A { static function f($orderId) { return fn() => A::f(orderId: 1); } }',
        'class A { static function f($order_id) { return fn() => A::f(order_id: 1); } }',
      ],
      'protected static method called by a child class' => [
        'class A { protected static function f($orderId) {} } class B extends A { static function g() { A::f(orderId: 1); } }',
        'class A { protected static function f($order_id) {} } class B extends A { static function g() { A::f(order_id: 1); } }',
      ],
      'private method of a trait called by its user' => [
        'trait T { private static function f($orderId) {} } class A { use T; static function g() { self::f(orderId: 1); } }',
        'trait T { private static function f($order_id) {} } class A { use T; static function g() { self::f(order_id: 1); } }',
      ],
      'method called on self' => ['class A { function f($orderId) { self::f(orderId: 1); } }', 'class A { function f($order_id) { self::f(order_id: 1); } }'],
      'method called on static' => ['class A { static function f($orderId) { static::f(orderId: 1); } }', 'class A { static function f($order_id) { static::f(order_id: 1); } }'],
      'method called on the class name' => ['class A { static function f($orderId) {} } a::f(orderId: 1); \A::f(orderId: 1);', 'class A { static function f($order_id) {} } a::f(order_id: 1); \A::f(order_id: 1);'],
      'private method called on the class name' => ['class A { private static function f($orderId) { A::f(orderId: 1); } }', 'class A { private static function f($order_id) { A::f(order_id: 1); } }'],
      'method called on an imported class name' => [
        'namespace A { class B { static function f($orderId) {} } } namespace C { use A\B as D; D::f(orderId: 1); }',
        'namespace A { class B { static function f($order_id) {} } } namespace C { use A\B as D; D::f(order_id: 1); }',
      ],
      'method of an enum' => ['enum A { static function f($orderId) {} } A::f(orderId: 1);', 'enum A { static function f($order_id) {} } A::f(order_id: 1);'],
      'method of a trait called through its user' => ['trait T { static function f($orderId) {} } class A { use T; } A::f(orderId: 1);', 'trait T { static function f($order_id) {} } class A { use T; } A::f(order_id: 1);'],
      'method of an anonymous class' => ['new class { function f($orderId) { $this->f(orderId: 1); } };', 'new class { function f($order_id) { $this->f(order_id: 1); } };'],
      'method of a class declared in a condition' => ['if ($a) { class A { function f($orderId) { $this->f(orderId: 1); } } }', 'if ($a) { class A { function f($order_id) { $this->f(order_id: 1); } } }'],
      'inherited method' => [
        'class A { static function f($orderId) {} } class B extends A { function g() { $this->f(orderId: 1); self::f(orderId: 1); parent::f(orderId: 1); } } B::f(orderId: 1);',
        'class A { static function f($order_id) {} } class B extends A { function g() { $this->f(order_id: 1); self::f(order_id: 1); parent::f(order_id: 1); } } B::f(order_id: 1);',
      ],
      'method called on the parent class name' => [
        'class A { function f($orderId) {} } class B extends A { function f($id) { A::f(orderId: 1); } }',
        'class A { function f($order_id) {} } class B extends A { function f($id) { A::f(order_id: 1); } }',
      ],
      'overridden method with another parameter name' => [
        'class A { static function f($orderId) {} } class B extends A { static function f($id) {} } B::f(orderId: 1); A::f(orderId: 1);',
        'class A { static function f($order_id) {} } class B extends A { static function f($id) {} } B::f(orderId: 1); A::f(order_id: 1);',
      ],
      'overridden method with the same parameter name' => [
        'class A { static function f($orderId) {} } class B extends A { static function f($orderId) { parent::f(orderId: $orderId); } } A::f(orderId: 1); B::f(orderId: 1);',
        'class A { static function f($order_id) {} } class B extends A { static function f($order_id) { parent::f(order_id: $order_id); } } A::f(order_id: 1); B::f(order_id: 1);',
      ],
      'private method with the name of a method in the child class' => [
        'class A { private function f($orderId) { $this->f(orderId: 1); } } class B extends A { function f($id) {} }',
        'class A { private function f($order_id) { $this->f(order_id: 1); } } class B extends A { function f($id) {} }',
      ],
      'method of an unrelated class' => [
        'class A { static function f($orderId) {} } class B { static function f($id) {} function g() { $this->f(orderId: 1); } } B::f(orderId: 1);',
        'class A { static function f($order_id) {} } class B { static function f($id) {} function g() { $this->f(orderId: 1); } } B::f(orderId: 1);',
      ],
      'unrelated classes that extend each other' => [
        'class A { function f($orderId) { $this->f(orderId: 1); } } class B extends C { function f($id) {} } class C extends B {}',
        'class A { function f($order_id) { $this->f(order_id: 1); } } class B extends C { function f($id) {} } class C extends B {}',
      ],
      'method of a class with a parent of another file' => [
        'class Z extends Y { function f($id) {} } class A extends Z { function f($orderId) { $this->f(orderId: 1); } }',
        'class Z extends Y { function f($id) {} } class A extends Z { function f($order_id) { $this->f(order_id: 1); } }',
      ],
      'method with another name' => ['class A { function f($orderId) { $this->g(orderId: 1); $a->g(orderId: 1); f(orderId: 1); } }', 'class A { function f($order_id) { $this->g(orderId: 1); $a->g(orderId: 1); f(orderId: 1); } }'],

      'import with the name of the method as an alias' => [
        'namespace N { use B as f; class A { static function f($orderId) { self::f(orderId: 1); } } }',
        'namespace N { use B as f; class A { static function f($order_id) { self::f(order_id: 1); } } }',
      ],

      // Constructors.
      'constructor' => ['class A { function __construct($orderId) {} } new A(orderId: 1); new \a(orderId: 1);', 'class A { function __construct($order_id) {} } new A(order_id: 1); new \a(order_id: 1);'],
      'constructor called in the class' => ['class A { function __construct($orderId) { new self(orderId: 1); new static(orderId: 1); } }', 'class A { function __construct($order_id) { new self(order_id: 1); new static(order_id: 1); } }'],
      'constructor called by a child class' => [
        'class A { function __construct($orderId) {} } class B extends A { function __construct($id) { parent::__construct(orderId: 1); new parent(orderId: 1); } } new B(orderId: 1);',
        'class A { function __construct($order_id) {} } class B extends A { function __construct($id) { parent::__construct(order_id: 1); new parent(order_id: 1); } } new B(orderId: 1);',
      ],
      'constructor inherited by a child class' => ['class A { function __construct($orderId) {} } class B extends A {} new B(orderId: 1);', 'class A { function __construct($order_id) {} } class B extends A {} new B(order_id: 1);'],
      'constructor of an anonymous class' => ['new class(orderId: 1) { function __construct($orderId) {} };', 'new class(order_id: 1) { function __construct($order_id) {} };'],
      'constructor inherited by an anonymous class' => ['class A { function __construct($orderId) {} } new class(orderId: 1) extends A {};', 'class A { function __construct($order_id) {} } new class(order_id: 1) extends A {};'],
      'attribute' => [
        'class A { function __construct($orderId) {} } #[B, A(orderId: 1)] function g(#[A(orderId: 1)] $a) {}',
        'class A { function __construct($order_id) {} } #[B, A(order_id: 1)] function g(#[A(order_id: 1)] $a) {}',
      ],
      'attribute with a nested attribute before it' => [
        'class A { function __construct($orderId) {} } #[B(static function (#[C] $a) {}), A(orderId: 1)] function g() {}',
        'class A { function __construct($order_id) {} } #[B(static function (#[C] $a) {}), A(order_id: 1)] function g() {}',
      ],
      'function called in an attribute' => [
        'function f($orderId) {} #[A(static function () { f(orderId: 1); })] function g() {}',
        'function f($order_id) {} #[A(static function () { f(order_id: 1); })] function g() {}',
      ],

      // Closures and callables.
      'argument of a named function next to a closure' => ['$a = function ($orderId) { f(orderId: 1); $this->f(orderId: 1); };', '$a = function ($order_id) { f(orderId: 1); $this->f(orderId: 1); };'],
      'argument of an unknown constructor' => ['function f($orderId) {} new $a(orderId: 1); new $a->b(orderId: 1);', 'function f($order_id) {} new $a(orderId: 1); new $a->b(orderId: 1);'],
      'invokable class' => ['class A { function __invoke($orderId) { $this->__invoke(orderId: 1); } }', 'class A { function __invoke($order_id) { $this->__invoke(order_id: 1); } }'],
      'method of the class with the name of a forwarding method' => [
        'function f($orderId) {} class A { function call($id) { $this->call(orderId: 1); } }',
        'function f($order_id) {} class A { function call($id) { $this->call(orderId: 1); } }',
      ],
      'method that __call() handles' => [
        'class A { function f($orderId) {} function __call($methodName, $arguments) { $this->g(orderId: 1, methodName: 2); } }',
        'class A { function f($order_id) {} function __call($method_name, $arguments) { $this->g(orderId: 1, methodName: 2); } }',
      ],
      'callable with another name' => ['function f($orderId) {} g("h", h(...), orderId: 1);', 'function f($order_id) {} g("h", h(...), orderId: 1);'],

      // Collected and unpacked arguments.
      'variadic parameter' => ['function f(...$orderIds) {} f(orderIds: 1);', 'function f(...$order_ids) {} f(orderIds: 1);'],
      'collected argument' => ['function f($orderId, ...$rest) {} f(orderId: 1, itemId: 2);', 'function f($order_id, ...$rest) {} f(order_id: 1, itemId: 2);'],
      'arguments read with func_get_args()' => ['function f($orderId) { return func_get_args(); } f(orderId: 1);', 'function f($order_id) { return func_get_args(); } f(order_id: 1);'],
      'unpacked array for another function' => ['function f($orderId) {} g(...["orderId" => 1]); array(...$b); $c = [...$b]; $d = f(...);', 'function f($order_id) {} g(...["orderId" => 1]); array(...$b); $c = [...$b]; $d = f(...);'],
      'unpacked list' => ['function f($orderId) {} f(...[1, 0 => 2, ...array("orderId"), [3 => 4]]);', 'function f($order_id) {} f(...[1, 0 => 2, ...array("orderId"), [3 => 4]]);'],
      'list for call_user_func_array()' => [
        'function f($orderId) {} \call_user_func_array("f", [1, function ($a, $b) {}]);',
        'function f($order_id) {} \call_user_func_array("f", [1, function ($a, $b) {}]);',
      ],
      'unpacked array for an unknown function' => ['function f($orderId) {} $a(...$b); $this->{$a}(...$b); call_user_func_array($a, $b);', 'function f($order_id) {} $a(...$b); $this->{$a}(...$b); call_user_func_array($a, $b);'],
      'positional call in a string' => ['class A { function f($orderId) { return "{$this->f(1, $a[0])} {$this->f("a:")} {$this->f()}"; } }', 'class A { function f($order_id) { return "{$this->f(1, $a[0])} {$this->f("a:")} {$this->f()}"; } }'],
      'call of another function in a string' => ['class A { function f($orderId) { return "{$this->g(id: 1, ...$a)} orderly"; } }', 'class A { function f($order_id) { return "{$this->g(id: 1, ...$a)} orderly"; } }'],
      'new name for an unknown function' => ['class A { function f($orderId) {} } $a->f(order_id: 1);', 'class A { function f($order_id) {} } $a->f(order_id: 1);'],
      'braces after a case' => [
        'function f($orderId) { switch ($orderId) { case 1: { f(orderId: 1); break; } default: {} } }',
        'function f($order_id) { switch ($order_id) { case 1: { f(order_id: 1); break; } default: {} } }',
      ],
      'closure in an array that unpacks another array' => ['$a = array(...$b, 1 => fn($orderId) => 1);', '$a = array(...$b, 1 => fn($order_id) => 1);'],
      'call_user_func_array() without arguments' => ['function f($orderId) {} call_user_func_array();', 'function f($order_id) {} call_user_func_array();'],
      'closure passed to a call in an unpacked argument' => [
        'g(...array_map(function ($orderId) { return $orderId; }, $a));',
        'g(...array_map(function ($order_id) { return $order_id; }, $a));',
      ],
      'arrow function passed to a call in an unpacked argument' => [
        'g($a, ...array_filter($b, fn($orderId) => $orderId));',
        'g($a, ...array_filter($b, fn($order_id) => $order_id));',
      ],
      'closure passed to a call in an argument next to an unpacked array' => [
        'g(array_map(static fn($orderId) => $orderId, $a), ...$b);',
        'g(array_map(static fn($order_id) => $order_id, $a), ...$b);',
      ],
      'method name passed to a call in an unpacked argument' => [
        'class A { function f($orderId) { g(...array_map([$this, "f"], $a)); } }',
        'class A { function f($order_id) { g(...array_map([$this, "f"], $a)); } }',
      ],
      'first-class callable passed to a call in an unpacked argument' => [
        'class A { function f($orderId) { g(...array_map($this->f(...), $a)); } }',
        'class A { function f($order_id) { g(...array_map($this->f(...), $a)); } }',
      ],
      'class name passed to a call in an unpacked argument' => [
        'class A { function __construct($orderId) { g(...h(A::class, $a)); } }',
        'class A { function __construct($order_id) { g(...h(A::class, $a)); } }',
      ],
      'unpacked array for a class of another file' => [
        'class A { function __construct($orderId) {} } new B(...$a); new \C\D(...$a);',
        'class A { function __construct($order_id) {} } new B(...$a); new \C\D(...$a);',
      ],
      'unpacked array for a parent class of another file' => [
        'class A { function __construct($orderId) {} } class C extends B { function __construct($a) { parent::__construct(...$a); new parent(...$a); } }',
        'class A { function __construct($order_id) {} } class C extends B { function __construct($a) { parent::__construct(...$a); new parent(...$a); } }',
      ],
      'callable name after an unpacked array in a nested call' => ['function f($orderId) {} g(...h(...[2], b: "f"), ...$a);', 'function f($order_id) {} g(...h(...[2], b: "f"), ...$a);'],
      'unpacked array for an inherited constructor of another file' => [
        'class A extends R {} class B extends A { function g() { new static(...$a); new parent(...$a); new A(...$a); } } class C { function __construct($orderId) {} }',
        'class A extends R {} class B extends A { function g() { new static(...$a); new parent(...$a); new A(...$a); } } class C { function __construct($order_id) {} }',
      ],
      'new in the text of a string' => [
        'class A { function __construct($orderId) {} function f() { return "new {$this->g($this->h())} new {$this->g()} (new)"; } }',
        'class A { function __construct($order_id) {} function f() { return "new {$this->g($this->h())} new {$this->g()} (new)"; } }',
      ],
      'ellipsis in the text of a string' => [
        'function f($orderId) { return ["orderId", "Wait... {$a->g()} ...", "${a}"]; }',
        'function f($order_id) { return ["orderId", "Wait... {$a->g()} ...", "${a}"]; }',
      ],
      'argument name in the text of a string' => [
        'function f($orderId) {} $a = "{$b} f(orderId: 1)";',
        'function f($order_id) {} $a = "{$b} f(orderId: 1)";',
      ],
      'method of a trait of the class' => [
        'trait T { function f($orderId) {} } trait U { use T; } class A { use U; function g() { $this->f(orderId: 1); } } class B extends A {}',
        'trait T { function f($order_id) {} } trait U { use T; } class A { use U; function g() { $this->f(order_id: 1); } } class B extends A {}',
      ],
    ];
  }

  /**
   * Test that an unsafe rename is reported without an auto-fix.
   *
   * @param string $code
   *   The code to check.
   */
  #[DataProvider('dataProviderUnsafeRename')]
  public function testUnsafeRename(string $code): void {
    $file = $this->processCode('<?php ' . $code);

    $this->assertGreaterThan(0, $file->getErrorCount());
    $this->assertSame(0, $file->getFixableCount());
  }

  public static function dataProviderUnsafeRename(): array {
    return [
      // Functions.
      'global function called in a namespace' => ['namespace { function f($orderId) {} } namespace A { f(orderId: 1); }'],
      'global function called next to a conditional function' => ['namespace { function f($orderId) {} } namespace A { if ($a) { function f($id) {} } f(orderId: 1); }'],
      'function declared twice' => ['if ($a) { function f($orderId) {} } else { function f($orderId) {} } f(orderId: 1);'],
      'function declared in a condition' => ['if (!function_exists("f")) { function f($orderId) {} } f(orderId: 1);'],

      // Methods.
      'method called on another object' => ['class A { function f($orderId) {} } $a->f(orderId: 1);'],
      'method called on a property' => ['class A { function f($orderId) { $this->a->f(orderId: 1); } }'],
      'method called on a new object' => ['class A { function f($orderId) {} } (new A())->f(orderId: 1);'],
      'method called on a class name in a variable' => ['class A { static function f($orderId) {} } $a::f(orderId: 1);'],
      'method called on a class name in a property' => ['class A { static function f($orderId) { $this->a::f(orderId: 1); } }'],
      'method called on this outside of a class' => ['class A { function f($orderId) {} } $a = function () { $this->f(orderId: 1); };'],
      'method called on a class of another file' => ['class A { static function f($orderId) {} } B::f(orderId: 1);'],
      'method called on a class that is declared in a condition' => ['if ($a) { class A { static function f($orderId) {} } } A::f(orderId: 1);'],
      'method called on a class that is declared twice' => ['class A { static function f($orderId) {} } class A { static function f($id) {} } A::f(orderId: 1);'],
      'method that a child class overrides' => ['class A { function f($orderId) { $this->f(orderId: 1); } } class B extends A { function f($id) {} }'],
      'static method that a child class overrides' => ['class A { static function f($orderId) { static::f(orderId: 1); } } class B extends A {} class C extends B { static function f($id) {} }'],
      'method that a child class in a condition overrides' => ['if ($a) { class A { function f($orderId) { $this->f(orderId: 1); } } class B extends A { function f($id) {} } }'],
      'method that a parent class calls' => ['class A { function g() { $this->f(orderId: 1); } } class B extends A { function f($orderId) {} }'],
      'method of a trait that its user overrides' => ['trait T { function f($orderId) { self::f(orderId: 1); } } class A { use T; function f($id) {} }'],
      'method of 2 traits' => ['trait T { static function f($orderId) {} } trait U { static function f($id) {} } class A { use T, U { T::f insteadof U; } } A::f(orderId: 1);'],
      'method of a trait with an alias' => ['trait T { static function f($orderId) {} } class A { use T { f as protected g; } static function h() { self::g(orderId: 1); } }'],
      'method with an unresolved ancestor before it' => ['class A { static function f($orderId) {} } class B extends A { use T; } B::f(orderId: 1);'],
      'method with an unresolved ancestor of a parent class' => ['class A { static function f($orderId) {} } class B extends D {} class C extends B {} C::f(orderId: 1);'],
      'class that extends itself' => ['class A { static function f($orderId) {} } class B extends B {} B::f(orderId: 1);'],
      'private method of a parent class' => ['class A { private function f($orderId) {} } class B extends A { function g() { $this->f(orderId: 1); } }'],
      'private static method called outside of the class' => ['class A { private static function f($orderId) {} static function __callStatic($name, $arguments) {} } A::f(orderId: 1);'],
      'private static method called by a child class' => ['class A { private static function f($orderId) {} static function __callStatic($name, $arguments) {} } class B extends A { static function g() { A::f(orderId: 1); } }'],
      'private method called on the class name by a child class' => ['class A { private function f($orderId) {} static function __callStatic($name, $arguments) {} } class B extends A { function g() { A::f(orderId: 1); } }'],
      'private method of a trait called by a child class of its user' => ['trait T { private function f($orderId) {} } class A { use T; function __call($name, $arguments) {} } class B extends A { function g() { $this->f(orderId: 1); } }'],
      'method of a trait that its user makes private' => ['trait T { static function f($orderId) {} } class A { use T { f as private; } static function __callStatic($name, $arguments) {} } A::f(orderId: 1);'],
      'method of a trait that its user makes private by a full name' => ['trait T { static function f($orderId) {} } class A { use T { T::f as /* a */ private; } static function __callStatic($name, $arguments) {} } A::f(orderId: 1);'],
      'method called on this in a closure' => ['class A { function f($orderId) { return function () { $this->f(orderId: 1); }; } }'],
      'method called on this in an arrow function' => ['class A { function f($orderId) { return fn() => $this->f(orderId: 1); } }'],
      'method called on self in a closure' => ['class A { static function f($orderId) { return static function () { self::f(orderId: 1); }; } }'],
      'constructor called on static in a closure' => ['class A { function __construct($orderId) { return fn() => new static(orderId: 1); } }'],
      'private static method called in a closure' => ['class A { private static function f($orderId) { return fn() => A::f(orderId: 1); } }'],
      'method called statically outside of the class' => ['class A { function f($orderId) {} static function __callStatic($name, $arguments) {} } A::f(orderId: 1);'],
      'method called statically in a static method' => ['class A { function f($orderId) {} static function g() { self::f(orderId: 1); } static function __callStatic($name, $arguments) {} }'],

      'method on parent in a trait' => ['trait U { function f($orderId) {} } trait T { use U; function g() { parent::f(orderId: 1); } }'],
      'method on parent that only a trait of the class has' => ['class A { function __call($a, $b) {} } trait T { function f($orderId) {} } class B extends A { use T; function g() { parent::f(orderId: 1); } }'],
      'method on parent without a parent class' => ['class A { function f($orderId) { parent::f(orderId: 1); } }'],
      'child class with an unresolved trait' => ['class A { function f($orderId) { $this->f(orderId: 1); } } class B extends A { use T; }'],
      'method that a trait of a child class overrides' => ['class A { function f($orderId) { $this->f(orderId: 1); } } trait T { function f($id) {} } class B extends A { use T; }'],
      'method of a trait that insteadof replaces' => ['trait T { function f($orderId) { self::f(orderId: 1); } } trait U { function f($id) {} } class A { use T, U { U::f insteadof T; } }'],
      'method that a class with an unknown parent declares' => ['class A { function f($orderId) { $this->f(orderId: 1); } } class C extends M {} class B extends C { function f($id) {} }'],
      'method of a trait that a user of its alias overrides' => ['trait T { function f($orderId) { $this->f(orderId: 1); } } class_alias("T", "U"); class A { use U; function f($id) {} }'],
      'private method called in a nested function' => ['class A { private static function f($orderId) {} function g() { function h() { A::f(orderId: 1); } } }'],
      'forwarding method of an unknown parent class' => ['class A extends R { function g() { $this->invoke(orderId: 1); } } function f($orderId) {}'],
      'forwarding method called on parent' => ['class A extends R { function g() { parent::newInstance(orderId: 1); } } function f($orderId) {}'],
      'attribute arguments read by name' => ['class A { function __construct($orderId) {} } #[A(orderId: 1)] function g() {} $a->getArguments();'],
      // Constructors.
      'constructor of a class of another file' => ['class A { function __construct($orderId) {} } new B(orderId: 1);'],
      'attribute of another file' => ['class A { function __construct($orderId) {} } #[B(orderId: 1)] function g() {}'],
      'constructor that a child class overrides' => ['class A { function __construct($orderId) { new static(orderId: 1); } } class B extends A { function __construct($id) {} }'],
      'private static method called on static that a child class overrides' => ['class A { private static function f($orderId) { static::f(orderId: 1); } } class B extends A { static function f($id) {} }'],
      'constructor of a class name in a variable' => ['class A { function __construct($orderId) {} } new $a(orderId: 1);'],
      'constructor of a class name in a property' => ['class A { function __construct($orderId) { new $this->a(orderId: 1); } }'],
      'constructor of a class name in an array' => ['class A { function __construct($orderId) { new $this->a["b"](orderId: 1); } }'],
      'constructor of a class name in an expression' => ['class A { function __construct($orderId) {} } new ($a)(orderId: 1);'],
      'constructor called by a container' => ['class A { function __construct($orderId) {} } $a->make(A::class, orderId: 1);'],
      'constructor called by a container with a string' => ['namespace N; class A { function __construct($orderId) {} } make("N\A", orderId: 1);'],

      // Closures and callables.
      'closure called through a variable' => ['$a = function ($orderId) {}; $a(orderId: 1);'],
      'arrow function called through a variable' => ['$a = fn($orderId) => 1; $a(orderId: 1);'],
      'closure called in place' => ['(function ($orderId) {})(orderId: 1);'],
      'closure called through a property' => ['class A { function g() { $this->a = fn($orderId) => 1; ($this->a)(orderId: 1); } }'],
      'closure passed with its argument' => ['g(function ($orderId) {}, orderId: 1);'],
      'function called through a variable' => ['function f($orderId) {} $a(orderId: 1);'],
      'function called through a string' => ['function f($orderId) {} "f"(orderId: 1);'],
      'invokable object' => ['class A { function __invoke($orderId) {} } $a(orderId: 1);'],
      'method called through an array' => ['class A { function f($orderId) { [$this, "f"](orderId: 1); } }'],
      'method with a name in a variable' => ['class A { function f($orderId) { $this->$a(orderId: 1); } }'],
      'method with a name in an expression' => ['class A { function f($orderId) { $this->{$a}(orderId: 1); } }'],
      'call_user_func()' => ['function f($orderId) {} \call_user_func($a, orderId: 1);'],
      'call_user_func_array()' => ['function f($orderId) {} call_user_func_array("f", ["orderId" => 1]);'],
      'fully qualified call_user_func_array()' => ['function f($orderId) {} \call_user_func_array("f", ["orderId" => 1]);'],
      'Closure::call()' => ['$a = function ($orderId) {}; $a->call($b, orderId: 1);'],
      'reflection' => ['class A { function __construct($orderId) {} } $a->newInstanceArgs(["orderId" => 1]);'],
      'callable name passed with its argument' => ['function f($orderId) {} g("\F", orderId: 1);'],
      'method name passed with its argument' => ['class A { static function f($orderId) {} } $a->g("A::f", orderId: 1);'],
      'first-class callable passed with its argument' => ['function f($orderId) {} g(\f(...), orderId: 1);'],

      // Collected and unpacked arguments.
      'argument that has the new name in the same call' => ['function f($orderId) {} f(orderId: 1, order_id: 2);'],
      'collected argument that has the new name' => ['function f($orderId, ...$rest) {} f(1, order_id: 2);'],
      'collected key that has the new name' => ['function f($orderId, ...$rest) {} f(1, ...["order_id" => 2]);'],
      'unpacked array' => ['function f($orderId) {} f(...["orderId" => 1]);'],
      'unpacked array in a variable' => ['function f($orderId, $a) {} $b = ["orderId" => 1]; f($a, ...$b);'],
      'arguments collected and passed on' => ['function f($orderId) {} function g(...$a) { f(...$a); } g(orderId: 1);'],
      'arguments passed on by __call()' => ['class A { function f($orderId) {} } class B { function __call($name, $a) { return $this->a->$name(...$a); } } $b->g(orderId: 1);'],

      'argument that has the new name' => ['function f($orderId) {} f(order_id: 1);'],
      'unpacked array in an array' => ['function f($orderId) {} f(...[1, ...$a]);'],
      'unpacked array with a key in a constant' => ['function f($orderId) {} f(...[1, A => 2]);'],
      'named arguments of call_user_func_array()' => ['function f($orderId) {} call_user_func_array(args: ["orderId" => 1], callback: ["f"][0]);'],
      'call_user_func_array() with an alias' => ['use function call_user_func_array as g; function f($orderId) {} g("f", ["orderId" => 1]);'],
      'call_user_func_array() in a variable' => ['function f($orderId) {} $a = "call_user_func_array"; $a("f", ["orderId" => 1]);'],
      'call_user_func() with an alias' => ['use function call_user_func as g; function f($orderId) {} g($a, orderId: 1);'],
      'call in eval()' => ['function f($orderId) {} eval("f(orderId: 1);");'],
      'unpacked variable' => ['function f($orderId) {} f(...$a);'],
      'unpacked variable for a method of another object' => ['class A { function f($orderId) {} } $a->f(...$b);'],
      'unpacked array for a passed function' => ['function f($orderId) {} array_map("f", ...$a);'],
      'unpacked array that contains a closure' => ['g(...[fn($orderId) => 1, ...$a]);'],
      'unpacked array next to a closure for a name in a string' => ['"f$a"(...$b, c: fn($orderId) => 1);'],
      'unpacked array for an anonymous class' => ['new class(...$a) { function __construct($orderId) {} };'],
      'closure for an anonymous class in a nested call' => ['g(new class(fn($orderId) => 1) {}, orderId: 1);'],
      'unpacked array that contains a closure in parentheses' => ['g(...array("a" => (fn($orderId) => 1)));'],
      'unpacked array with the name and a closure in a nested call' => ['g(...array_merge([fn($orderId) => 1], ["orderId" => 1]));'],
      'unpacked array with the name and a callable in a nested call' => ['function f($orderId) {} g(...array_merge(["f"], ["orderId" => 1]));'],
      'closure in a nested call passed with its argument' => ['g(h(function ($orderId) {}), orderId: 1);'],
      'callable in a nested call passed with its argument' => ['function f($orderId) {} g(h(f(...)), orderId: 1);'],
      'callable after a nested call' => ['function f($orderId) {} g(h(1), "f", ...$a);'],
      'unpacked array with the name for a class of another file' => ['class A { function __construct($orderId) {} } new B(...["orderId" => 1]);'],
      'unpacked array with the name for a parent class of another file' => ['class A { function __construct($orderId) {} } class C extends B { function g() { parent::__construct(...["orderId" => 1]); } }'],
      'unpacked array for a constructor of the user of a trait' => ['trait T { function g() { new self(...$a); } } class A { use T; function __construct($orderId) {} }'],
      'unpacked array for a constructor called on a variable' => ['class A { function __construct($orderId) {} } class B extends A { function g($a) { $a::__construct(...$b); } }'],
      'unpacked array for a constructor of a parent class' => ['class A { function __construct($orderId) {} } class B extends A { use T; function g() { new self(...$a); } }'],
      'unpacked array for a constructor of a parent class of the user of a trait' => ['trait T { function g() { new parent(...$a); } } class A { function __construct($orderId) {} } class B extends A { use T; }'],
      'unpacked array with the name for an inherited constructor of another file' => ['class A extends R {} new A(...["orderId" => 1]); class C { function __construct($orderId) {} }'],
      'unpacked array for a class name in a variable' => ['class A { function __construct($orderId) {} } new $a(...$b);'],
      'unpacked array for static in a closure' => ['class A { function __construct($orderId) { return fn() => new static(...$a); } }'],
      'unpacked array for a class that is declared twice' => ['if ($a) { class A { function __construct($orderId) {} } } else { class A {} } new A(...$b);'],
      'unpacked array for parent in a closure' => ['class A { function __construct($orderId) {} } class C extends B { function g() { return fn() => parent::__construct(...$a); } }'],
      'unpacked array for a method of a property' => ['class A { function f($orderId) { $this->a->f(...$b); } }'],
      'property name with an unknown function' => ['class A { public $orderId; function f($orderId) {} } $a(...$b);'],
      'promoted property name with an unknown function' => ['class A { function __construct(protected readonly ?int $orderId) {} function f($orderId) {} } $a(...$b);'],
      'variable names with an unknown function' => ['function f($orderId) {} $a(...get_defined_vars());'],
      'variable names of an uppercase function with an unknown function' => ['function f($orderId) {} $a(...GET_DEFINED_VARS());'],
      'name after an escape sequence with an unknown function' => ['function f($orderId) {} $a(...explode("\n", "a\norderId"));'],
      // Strings.
      'constructor in a string' => ['class A { function __construct($orderId) {} function f() { return "{$this->g(new A(...$a))}"; } }'],
      'constructor after braces in a string' => ['class A { function __construct($orderId) {} function f() { return "{$this->g(match (1) { default => 1 }, new A(...$a))}"; } }'],
      'constructor after a quoted brace in a string' => ['class A { function __construct($orderId) {} function f() { return "{$this->g(\'}\', new A(...$a))}"; } }'],
      'constructor in the second expression of a string' => ['class A { function __construct($orderId) {} function f() { return "new {$this->g()} ${a} {$this->g(new A(...$a))}"; } }'],
      'constructor after another constructor in a string' => ['class A { function __construct($orderId) {} function f() { return "{$this->g(new B, new A(...$a))}"; } }'],
      'closure called in a string' => ['$a = function ($orderId) {}; $b = "{$a(orderId: 1)}";'],
      'unpacked array for an unknown function in a string' => ['function f($orderId) {} $a = ["orderId" => 1]; $b = "{$c(...$a)}";'],
      'call after a dollar sign and a brace' => ['function f($orderId) {} $a = "${f(orderId: "x")}";'],
      'call in a string' => ['class A { function f($orderId) { return "{$this->f(orderId: 1)}"; } }'],
      'call in a multiline string' => ["class A { function f(\$orderId) { return \"a\n{\$this->f(\n  orderId: 1)}\"; } }"],
      'call in a heredoc' => ["class A { function f(\$orderId) { return <<<TXT\n{\$this->f(1, orderId : 1)}\nTXT;\n} }"],

      // Unfinished code.
      'call without a closing parenthesis' => ['class A { function f($orderId) { $this->f(orderId: $orderId; } }'],
      'call at the end of the file' => ['function f($orderId) {} f(orderId: '],
      'call with 2 closing parentheses' => ['function f($orderId) {} f(orderId: 1));'],
      'call with an array that is not closed' => ['function f($orderId) {} f(...[1, 2);'],
      'unpacked array without a closing parenthesis' => ['function f($orderId) {} f(...$a;'],
      'call_user_func_array() that is not finished' => ['function f($orderId) {} call_user_func_array('],
      'argument name outside of parentheses' => ['function f($orderId) {} $a = [1, orderId: 1];'],
      'attribute without a closing bracket' => ['function f($orderId) {} #[A(orderId: 1) function g() {}'],
      'attribute without a closing parenthesis' => ['function f($orderId) {} #[A(orderId: 1] function g() {}'],
      'call in a string without a closing quote' => ['function f($orderId) {} $a = "{$b->f('],
      'string without a closing quote' => ["function f(\$orderId) {} \$a = 'b; f(orderId: 1);"],
      'heredoc without a closing marker' => ["function f(\$orderId) {} \$a = <<<TXT\n{\$b->f(orderId: 1"],
      'block without a closing brace' => ['function f($orderId) {} if ($a) { f(orderId: 1);'],
      'call with a bracket that is not opened' => ['function f($orderId) {} f(orderId: 1]);'],
      'brace without a block' => ['function f($orderId) {} } f(orderId: 1);'],
    ];
  }

  /**
   * Test that a comment at any position of a call does not change the result.
   *
   * @param string $code
   *   The code to check.
   * @param string|null $expected
   *   The fixed code, or NULL when the rename is unsafe.
   */
  #[DataProvider('dataProviderComments')]
  public function testComments(string $code, ?string $expected): void {
    if ($expected !== NULL) {
      $this->assertSame('<?php ' . $expected, $this->fixCode('<?php ' . $code));

      return;
    }

    $file = $this->processCode('<?php ' . $code);

    $this->assertGreaterThan(0, $file->getErrorCount());
    $this->assertSame(0, $file->getFixableCount());
  }

  public static function dataProviderComments(): \Iterator {
    $comments = [
      'slashes' => "// a\n",
      'hash' => "# a\n",
      'block' => '/* a */',
      'doc' => '/** @a b */',
      'phpcs:ignore' => "// phpcs:ignore A.B.C\n",
      'phpcs:disable' => "// phpcs:disable A.B.C\n",
    ];
    // '%1$s' is the comment, '%2$s' and '%3$s' are the name of the parameter
    // and of an argument that passes it.
    $safe = [
      'before the operator' => 'class A { function f($%2$s) { $this %1$s->f(%3$s: 1); } }',
      'after the operator' => 'class A { function f($%2$s) { $this-> %1$s f(%3$s: 1); } }',
      'after the nullsafe operator' => 'class A { function f($%2$s) { $this?-> %1$s f(%3$s: 1); } }',
      'before a double colon' => 'class A { static function f($%2$s) { self %1$s::f(%3$s: 1); } }',
      'after a double colon' => 'class A { static function f($%2$s) { self:: %1$s f(%3$s: 1); } }',
      'before the parenthesis' => 'function f($%2$s) {} f %1$s(%3$s: 1);',
      'before the argument name' => 'function f($%2$s) {} f(%1$s %3$s: 1);',
      'after a comma' => 'function f($a, $%2$s) {} f(1, %1$s %3$s: 1);',
      'before the colon' => 'function f($%2$s) {} f(%3$s %1$s: 1);',
      'after the colon' => 'function f($%2$s) {} f(%3$s: %1$s 1);',
      'after new' => 'class A { function __construct($%2$s) {} } new %1$s A(%3$s: 1);',
      'after a class name' => 'class A { function __construct($%2$s) {} } new A %1$s(%3$s: 1);',
      'before the name of an attribute' => 'class A { function __construct($%2$s) {} } #[%1$s A(%3$s: 1)] function g() {}',
      'before the name of a function' => 'function %1$s f($%2$s) {} f(%3$s: 1);',
      'before the name of a parent class' => 'class A { function f($%2$s) {} } class B extends %1$s A { function g() { $this->f(%3$s: 1); } }',
      'in an import' => 'namespace N { function f($%2$s) {} } namespace M { use %1$s function %1$s N\f %1$s as %1$s g; g(%3$s: 1); }',
      'after the use of a closure' => 'namespace N; class A { static function f($%2$s) {} } $b = function () use %1$s($a) { A; }; A::f(%3$s: 1);',
      'after the operator before the name of a function' => 'function f($%2$s) {} $a-> %1$s f(orderId: 1);',
      'after the nullsafe operator before the name of a function' => 'function f($%2$s) {} $a?-> %1$s f(orderId: 1);',
      'after a double colon before the name of a function' => 'function f($%2$s) {} A:: %1$s f(orderId: 1);',
      'after new before the name of a function' => 'function f($%2$s) {} new %1$s F(orderId: 1);',
      'in an unpacked list' => 'function f($%2$s) {} f(...%1$s [%1$s 1 %1$s, 1 %1$s => %1$s 2 %1$s] %1$s);',
      'in a first-class callable' => 'function f($%2$s) {} $a = f %1$s(%1$s ... %1$s);',
    ];
    $unsafe = [
      'after the operator of another object' => 'class A { function f($%2$s) {} } $a-> %1$s f(orderId: 1);',
      'after new before a variable' => 'class A { function __construct($%2$s) {} } new %1$s $a(orderId: 1);',
      'before an unpacked array' => 'function f($%2$s) {} f(%1$s ...$a);',
      'before an unpacked array after a comma' => 'function f($a, $%2$s) {} f(1, %1$s ...$a);',
      'after an ellipsis' => 'function f($%2$s) {} f(...%1$s $a);',
      'before an unpacked array in a list' => 'function f($%2$s) {} f(...[%1$s ...$a]);',
      'before a key in a list' => 'function f($%2$s) {} f(...[%1$s "orderId" => 1]);',
      'before the parenthesis of a forwarding function' => 'function f($%2$s) {} call_user_func_array %1$s("f", ["orderId" => 1]);',
      'before the array of a forwarding function' => 'function f($%2$s) {} call_user_func_array("f", %1$s $a);',
      'in a passed first-class callable' => 'function f($%2$s) {} g(f %1$s(%1$s ... %1$s), orderId: 1);',
      'in a passed class name' => 'class A { function __construct($%2$s) {} } g(A:: %1$s class, orderId: 1);',
      'in a trait use' => 'trait T { static function f($%2$s) {} } class A { use T { f as %1$s protected %1$s g; } static function h() { self::g(orderId: 1); } }',
    ];

    foreach ($comments as $kind => $comment) {
      foreach ($safe as $position => $code) {
        yield $kind . ' ' . $position => [sprintf($code, $comment, 'orderId', 'orderId'), sprintf($code, $comment, 'order_id', 'order_id')];
      }

      foreach ($unsafe as $position => $code) {
        yield $kind . ' ' . $position => [sprintf($code, $comment, 'orderId'), NULL];
      }
    }
  }

  /**
   * Test that the lookup visits an ancestor 1 time for all paths to it.
   *
   * Every layer of interfaces doubles the number of paths, so a lookup that
   * follows each path does not end.
   *
   * @param string $code
   *   The code to check, without the layers.
   * @param int $expected_fixable_count
   *   The number of fixable violations.
   */
  #[DataProvider('dataProviderSharedAncestors')]
  public function testSharedAncestors(string $code, int $expected_fixable_count): void {
    $layers = 'interface L0 {} interface R0 {}';

    for ($i = 1; $i <= 40; $i++) {
      $layers .= sprintf(' interface L%1$d extends L%2$d, R%2$d {} interface R%1$d extends L%2$d, R%2$d {}', $i, $i - 1);
    }

    $file = $this->processCode('<?php ' . $layers . $code);

    $this->assertSame(1, $file->getErrorCount());
    $this->assertSame($expected_fixable_count, $file->getFixableCount());
  }

  public static function dataProviderSharedAncestors(): array {
    return [
      'method without a declaration' => ['class A { function f($orderId) {} } class B implements L40 { function g() { $this->f(orderId: 1); } }', 0],
      'method of an unrelated class' => ['class A { function f($orderId) { $this->f(orderId: 1); } } class B implements L40 { function f($id) {} }', 1],
    ];
  }

}
