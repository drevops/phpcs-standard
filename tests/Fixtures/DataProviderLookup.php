<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Fixtures;

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Test fixture with every form that names a data provider.
 *
 * The providers with the 'Other' suffix are declared before their tests and do
 * not match the test names.
 */
class DataProviderLookup extends TestCase {

  public static function dataProviderLoginOther(): array {
    return [];
  }

  public static function dataProviderLogoutOther(): array {
    return [];
  }

  public static function dataProviderResetOther(): array {
    return [];
  }

  public static function dataProviderQualifiedOther(): array {
    return [];
  }

  public static function dataProviderPairOther(): array {
    return [];
  }

  public static function dataProviderOwnOther(): array {
    return [];
  }

  /**
   * @dataProvider dataProviderFirst
   */
  public function testFirst($data) {}

  public static function dataProviderFirst(): array {
    return [];
  }

  public function testSecond() {}

  #[DataProvider('dataProviderOwnOther')]
  public function testOwn($data) {}

  #[DataProvider('dataProviderLoginOther')]
  #[Group('smoke')]
  public function testLogin($data) {}

  #[DataProvider('dataProviderLogoutOther')]
  final public static function testLogout($data) {}

  #[\PHPUnit\Framework\Attributes\DataProvider('dataProviderResetOther')]
  public function testReset($data) {}

  #[Attributes\DataProvider('dataProviderQualifiedOther')]
  public function testQualified($data) {}

  /**
   * @dataProvider dataProviderPair
   * @dataProvider dataProviderPairOther
   */
  public function testPair($data) {}

  public static function dataProviderPair(): array {
    return [];
  }

  /**
   * @dataProvider External::dataProviderLoginOther
   */
  #[DataProviderExternal(External::class, 'dataProviderLoginOther')]
  public function testExternal($data) {}

}
