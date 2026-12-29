<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Fixtures;

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Test fixture with data providers without the prefix, named in every form.
 */
class DataProviderPrefixForms extends TestCase {

  /**
   * @dataProvider provideAnnotation
   */
  public function testAnnotation($data) {}

  public static function provideAnnotation(): array {
    return [];
  }

  #[DataProvider('provideAttribute')]
  public function testAttribute($data) {}

  public static function provideAttribute(): array {
    return [];
  }

  /**
   * @dataProvider provideBoth
   */
  #[DataProvider('provideBoth')]
  public function testBoth($data) {}

  public static function provideBoth(): array {
    return [];
  }

  #[Attributes\DataProvider('provideQualified')]
  public function testQualified($data) {}

  public static function provideQualified(): array {
    return [];
  }

  #[\PHPUnit\Framework\Attributes\DataProvider('provideFullyQualified')]
  public function testFullyQualified($data) {}

  public static function provideFullyQualified(): array {
    return [];
  }

  #[DataProvider(methodName: 'provideNamed')]
  public function testNamed($data) {}

  public static function provideNamed(): array {
    return [];
  }

  #[Group('smoke'), DataProvider('provideFirst'), DataProvider('provideSecond')]
  public function testSeveral($data) {}

  public static function provideFirst(): array {
    return [];
  }

  public static function provideSecond(): array {
    return [];
  }

  #[DataProviderExternal(External::class, 'provideExternal')]
  public function testExternal($data) {}

  public static function provideExternal(): array {
    return [];
  }

}
