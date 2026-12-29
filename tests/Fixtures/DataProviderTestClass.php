<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class ShortParent extends TestCase {
  public function providerShort() { return []; }
  /**
   * @dataProvider providerShort
   */
  public function testLogin() {}
}

class QualifiedParent extends PHPUnit\Framework\TestCase {
  public function providerQualified() { return []; }
  /**
   * @dataProvider providerQualified
   */
  public function testLogin() {}
}

class NonTestParent {
  public function providerNonTest() { return []; }
  /**
   * @dataProvider providerNonTest
   */
  public function testLogin() {}
}

class FullyQualifiedParent extends \PHPUnit\Framework\TestCase {
  public function providerFullyQualified() { return []; }
  /**
   * @dataProvider providerFullyQualified
   */
  public function testLogin() {}
}
