<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Test for the Renovate configuration.
 */
#[CoversNothing]
class RenovateConfigTest extends TestCase {

  /**
   * Test that an update type stays open for a maintainer.
   */
  #[DataProvider('dataProviderUpdateTypeIsNotAutomerged')]
  public function testUpdateTypeIsNotAutomerged(string $update_type): void {
    $config = json_decode((string) file_get_contents(__DIR__ . '/../../renovate.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertIsArray($config);
    $this->assertIsArray($config['packageRules']);

    $automerge = $config['automerge'];

    foreach ($config['packageRules'] as $rule) {
      $this->assertIsArray($rule);
      $update_types = $rule['matchUpdateTypes'] ?? [$update_type];
      $this->assertIsArray($update_types);

      if (in_array($update_type, $update_types, TRUE)) {
        $automerge = $rule['automerge'] ?? $automerge;
      }
    }

    $this->assertFalse($automerge);
  }

  /**
   * Data provider for testUpdateTypeIsNotAutomerged().
   */
  public static function dataProviderUpdateTypeIsNotAutomerged(): \Iterator {
    yield 'major' => ['major'];
    yield 'digest' => ['digest'];
  }

}
