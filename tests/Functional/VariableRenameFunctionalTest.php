<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Functional test for variable renames by phpcbf.
 */
#[CoversNothing]
class VariableRenameFunctionalTest extends FunctionalTestCase {

  public const string BOTH_SNIFFS = 'DrevOps.NamingConventions.LocalVariableNaming,DrevOps.NamingConventions.ParameterNaming';

  /**
   * Test that phpcbf renames every use of a variable, or none of them.
   *
   * @param string $code
   *   The code to fix.
   * @param string $expected
   *   The fixed code.
   * @param string $sniffs
   *   The sniffs to run.
   */
  #[DataProvider('dataProviderRename')]
  public function testRename(string $code, string $expected, string $sniffs = self::BOTH_SNIFFS): void {
    $file = static::$tmp . DIRECTORY_SEPARATOR . 'rename.php';
    file_put_contents($file, "<?php\n" . $code . "\n");

    $this->assertSame("<?php\n" . $expected . "\n", $this->runPhpcbf($file, $sniffs));
  }

  public static function dataProviderRename(): array {
    $parameter_sniff = 'DrevOps.NamingConventions.ParameterNaming';

    $unchanged = [
      'escaped interpolation only' => 'function f() { return "\$fooBar"; }',
      'compact' => 'function f() { $fooBar = 1; return compact(\'fooBar\'); }',
      'fully qualified compact' => 'function f() { $fooBar = 1; return \compact(\'fooBar\'); }',
      'compact with a dynamic name' => 'function f($names) { $fooBar = 1; return compact($names); }',
      'compact of a parameter' => 'function f($fooBar) { return compact(\'fooBar\'); }',
      'extract' => 'function f(array $values) { extract($values); return $fooBar; }',
      'variable variable' => 'function f($name) { $fooBar = 1; return $$name; }',
      'global statement' => 'function f() { global $fooBar; return $fooBar; }',
      'file scope variable of a global statement' => '$fooBar = 1; function f() { global $fooBar; }',
      'taken name' => 'function f() { $fooBar = 1; $foo_bar = 2; return $fooBar; }',
      'name taken by a parameter' => 'function f($foo_bar) { $fooBar = 1; }',
      'parameter with a taken name' => 'function f($fooBar) { $foo_bar = 1; }',
      '2 names with the same fix' => 'function f() { $fooBar = 1; $FooBar = 2; }',
      'name taken in an importing closure' => 'function f() { $fooBar = 1; return function () use ($fooBar) { $foo_bar = 2; return $fooBar; }; }',
      'name of a parameter of an importing closure' => 'function f() { $fooBar = 1; return function ($foo_bar) use ($fooBar) {}; }',
      'reserved name' => 'function f() { $This = 1; }',
      'quoted name in an interpolated expression' => 'function f($a) { $fooBar = 1; return "{$a[\'$fooBar\']}"; }',
      'name inside a quoted key' => 'function f($a) { $fooBar = 1; return "{$a[\'prefix $fooBar\']}"; }',
      'name inside a quoted key with an escaped quote' => 'function f($a) { $fooBar = 1; return "{$a[\'it\\\'s $fooBar\']}"; }',
      'name inside a quoted key after a dollar brace' => 'function f($a) { $fooBar = 1; return "${a[\'prefix $fooBar\']}"; }',
      'name inside a quoted key of a heredoc' => "function f(\$a) { \$fooBar = 1; return <<<TXT\n{\$a['prefix \$fooBar']}\nTXT;\n}",
      'static property in an interpolated expression' => 'function f($a) { $fooBar = 1; return "{$a::$fooBar}"; }',
      'static property after a space in an interpolated expression' => 'function f($a) { $fooBar = 1; return "{$a:: $fooBar}"; }',
      'static property on the next line of a string' => "function f(\$a) { \$fooBar = 1; return \"{\$a::\n\$fooBar}\"; }",
      'static property on the next line of a heredoc' => "function f(\$a) { \$fooBar = 1; return <<<TXT\n{\$a::\n\$fooBar}\nTXT;\n}",
      'property of an anonymous class' => 'return new class { public $isAllowed = TRUE; public function f() { return $this->isAllowed; } };',
      'nullable self property' => 'class A { private static ?self $theInstance = NULL; public static function f() { return self::$theInstance; } }',
      'second property of a declaration' => 'class A { public $a, $fooBar; }',
      'union type property' => 'class A { private bool|null $fooBar = NULL; }',
      'promoted union type property' => 'class A { public function __construct(private bool|null $fooBar) {} public function f() { return $this->fooBar; } }',
      'promoted property of an anonymous class' => 'return new class(1) { public function __construct(private int|null $fooBar) {} };',
    ];

    $data = array_map(static fn(string $code): array => [$code, $code], $unchanged);

    return $data + [
      'double quoted string' => [
        'function f() { $fooBar = 1; return "$fooBar {$fooBar} ${fooBar} \$fooBar \\\\$fooBar $fooBarBaz"; }',
        'function f() { $foo_bar = 1; return "$foo_bar {$foo_bar} ${foo_bar} \$fooBar \\\\$foo_bar $fooBarBaz"; }',
      ],
      'quoted value in a string' => [
        'function f() { $fooBar = 1; return "a = \'$fooBar\' AND b = \'{$fooBar[\'k\']}\'"; }',
        'function f() { $foo_bar = 1; return "a = \'$foo_bar\' AND b = \'{$foo_bar[\'k\']}\'"; }',
      ],
      'key after a quoted key' => [
        'function f($a) { $fooBar = 1; return "{$a[\'x\'][$fooBar]} it\'s $fooBar"; }',
        'function f($a) { $foo_bar = 1; return "{$a[\'x\'][$foo_bar]} it\'s $foo_bar"; }',
      ],
      'multiline string' => [
        "function f(\$a) { \$fooBar = 1; return \"{\$a::\$baz}\n\$fooBar\"; }",
        "function f(\$a) { \$foo_bar = 1; return \"{\$a::\$baz}\n\$foo_bar\"; }",
      ],
      'single quoted string' => [
        'function f() { $fooBar = 1; return \'$fooBar\'; }',
        'function f() { $foo_bar = 1; return \'$fooBar\'; }',
      ],
      'heredoc' => [
        "function f() { \$fooBar = 1; return <<<TXT\nA \$fooBar\nB {\$fooBar->baz}\nTXT;\n}",
        "function f() { \$foo_bar = 1; return <<<TXT\nA \$foo_bar\nB {\$foo_bar->baz}\nTXT;\n}",
      ],
      'nowdoc' => [
        "function f() { \$fooBar = 1; return <<<'TXT'\nA \$fooBar\nTXT;\n}",
        "function f() { \$foo_bar = 1; return <<<'TXT'\nA \$fooBar\nTXT;\n}",
      ],
      'string in another function' => [
        'function f() { $fooBar = 1; } function g($fooBar) { return compact(\'fooBar\'); }',
        'function f() { $foo_bar = 1; } function g($fooBar) { return compact(\'fooBar\'); }',
      ],
      'compact of another variable' => [
        'function f() { $fooBar = 1; $baz = 1; return compact(\'baz\'); }',
        'function f() { $foo_bar = 1; $baz = 1; return compact(\'baz\'); }',
      ],
      'method named like a scope function' => [
        'function f($a) { $fooBar = 1; return $a->extract($fooBar); }',
        'function f($a) { $foo_bar = 1; return $a->extract($foo_bar); }',
      ],
      'name used in an unrelated closure' => [
        'function f() { $fooBar = 1; return function () { $foo_bar = 2; }; }',
        'function f() { $foo_bar = 1; return function () { $foo_bar = 2; }; }',
      ],
      'variable static method call' => [
        'function f() { $fooBar = \'g\'; return A::$fooBar(); }',
        'function f() { $foo_bar = \'g\'; return A::$foo_bar(); }',
      ],
      'static property with the same name' => [
        'function f() { $fooBar = A::$fooBar; }',
        'function f() { $foo_bar = A::$fooBar; }',
      ],
      'parameter in the body' => [
        'function f($fooBar) { if ($fooBar) { return "$fooBar"; } return fn() => $fooBar; }',
        'function f($foo_bar) { if ($foo_bar) { return "$foo_bar"; } return fn() => $foo_bar; }',
        $parameter_sniff,
      ],
      'parameter in the body with LocalVariableNaming disabled' => [
        "// phpcs:disable DrevOps.NamingConventions.LocalVariableNaming\nfunction f(\$fooBar) { return \$fooBar; }",
        "// phpcs:disable DrevOps.NamingConventions.LocalVariableNaming\nfunction f(\$foo_bar) { return \$foo_bar; }",
      ],
      'parameter in a comment of the body' => [
        "function f(\$fooBar) {\n  /** @var \\A \$fooBar */\n  \$fooBar = g();\n}",
        "function f(\$foo_bar) {\n  /** @var \\A \$foo_bar */\n  \$foo_bar = g();\n}",
      ],
    ];
  }

  /**
   * Test that a variable without a safe rename is reported as not fixable.
   */
  public function testUnsafeRenameIsReported(): void {
    $file = static::$tmp . DIRECTORY_SEPARATOR . 'rename.php';
    file_put_contents($file, "<?php\nfunction f(\$barBaz) { \$fooBar = 1; return compact('fooBar', 'barBaz'); }\n");

    $this->runPhpcs($file, [
      [
        'message' => 'Variable "$barBaz" is not in snakeCase format; try "$bar_baz"',
        'source' => 'DrevOps.NamingConventions.ParameterNaming.NotSnakeCase',
        'fixable' => FALSE,
      ],
      [
        'message' => 'Variable "$fooBar" is not in snakeCase format; try "$foo_bar"',
        'source' => 'DrevOps.NamingConventions.LocalVariableNaming.NotSnakeCase',
        'fixable' => FALSE,
      ],
    ]);
  }

}
