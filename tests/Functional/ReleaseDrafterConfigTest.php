<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Test for the Release Drafter configuration.
 */
#[CoversNothing]
class ReleaseDrafterConfigTest extends TestCase {

  /**
   * Test that the title escapes cover every character that forms a link.
   */
  public function testTitleEscapes(): void {
    $config = (string) file_get_contents(__DIR__ . '/../../.github/release-drafter.yml');

    preg_match("/^change-title-escapes: '([^']+)'$/m", $config, $matches);
    $escapes = $matches[1] ?? '';

    foreach (['\\', '<', '[', '@', '`', ':', '.'] as $character) {
      $this->assertStringContainsString($character, $escapes);
    }
  }

}
