<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Tests the data provider sniffs against several class declarations.
 */
#[CoversNothing]
class DataProviderTestClassFunctionalTest extends FunctionalTestCase {

  /**
   * {@inheritdoc}
   */
  protected string $sniffSource = 'DrevOps.TestingPractices.';

  /**
   * Tests that each sniff checks only the test classes within the file.
   */
  public function testClassDeclarations(): void {
    $violations = $this->runPhpcsJson(static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderTestClass.php');
    $this->assertCount(9, $violations);
    $sources = [];
    foreach ($violations as $violation) {
      $this->assertIsString($violation['source']);
      $sources[] = $violation['source'];
    }

    $this->assertEqualsCanonicalizing([
      'DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix' => 3,
      'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName' => 3,
      'DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest' => 3,
    ], array_count_values($sources));
  }

}
