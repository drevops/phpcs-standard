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
