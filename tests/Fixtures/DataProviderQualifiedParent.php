<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Fixtures;

use PHPUnit\Framework;

/**
 * Test fixture with a parent class in a qualified name.
 */
class DataProviderQualifiedParent extends Framework\TestCase {

  public static function providerLoginOther(): array {
    return [];
  }

  /**
   * @dataProvider providerLoginOther
   */
  public function testLogin(string $name): void {}

}

/**
 * Test fixture with a parent class in a fully qualified name.
 */
class DataProviderFullyQualifiedParent extends \PHPUnit\Framework\TestCase {

  public static function providerLogoutOther(): array {
    return [];
  }

  /**
   * @dataProvider providerLogoutOther
   */
  public function testLogout(string $name): void {}

}
