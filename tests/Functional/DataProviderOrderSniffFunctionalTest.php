<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional integration test for DataProviderOrderSniff.
 */
#[CoversNothing]
class DataProviderOrderSniffFunctionalTest extends FunctionalTestCase {

  /**
   * {@inheritdoc}
   */
  protected string $sniffSource = 'DrevOps.TestingPractices.DataProviderOrder';

  #[Group('smoke')]
  public function testSmoke(): void {
    $this->runPhpcs(static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderOrderValid.php');
  }

  /**
   * Tests that correct provider ordering passes.
   */
  public function testCorrectOrderingPasses(): void {
    $this->runPhpcs(
      static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderOrderValid.php',
      []
    );
  }

  /**
   * Tests that incorrect provider ordering is detected.
   */
  public function testIncorrectOrderingDetected(): void {
    $this->runPhpcs(
      static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderOrderInvalid.php',
      [
        [
          'message' => 'Data provider method "dataProviderUserLogin" (line 20) appears before test method "testUserLogin" (line 32). Providers should be defined after their test methods',
          'source' => 'DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderEmailValidation" (line 41) appears before test method "testEmailValidation" (line 52). Providers should be defined after their test methods',
          'source' => 'DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderAuthentication" (line 61) appears before test method "testAuthentication" (line 71). Providers should be defined after their test methods',
          'source' => 'DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest',
          'fixable' => FALSE,
        ],
      ]
    );
  }

  /**
   * Tests that providers are found in every form that names them.
   */
  public function testProviderLookup(): void {
    $this->runPhpcs(
      static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderLookup.php',
      [
        [
          'message' => 'Data provider method "dataProviderLoginOther" (line 21) appears before test method "testLogin" (line 61). Providers should be defined after their test methods',
          'source' => 'DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderLogoutOther" (line 25) appears before test method "testLogout" (line 64). Providers should be defined after their test methods',
          'source' => 'DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderResetOther" (line 29) appears before test method "testReset" (line 67). Providers should be defined after their test methods',
          'source' => 'DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderQualifiedOther" (line 33) appears before test method "testQualified" (line 70). Providers should be defined after their test methods',
          'source' => 'DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderPairOther" (line 37) appears before test method "testPair" (line 76). Providers should be defined after their test methods',
          'source' => 'DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderOwnOther" (line 41) appears before test method "testOwn" (line 57). Providers should be defined after their test methods',
          'source' => 'DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest',
          'fixable' => FALSE,
        ],
      ]
    );
  }

  /**
   * Tests that a class with a qualified parent name is checked.
   */
  public function testQualifiedParentName(): void {
    $this->runPhpcs(
      static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderQualifiedParent.php',
      [
        [
          'message' => 'Data provider method "providerLoginOther" (line 14) appears before test method "testLogin" (line 21). Providers should be defined after their test methods',
          'source' => 'DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "providerLogoutOther" (line 30) appears before test method "testLogout" (line 37). Providers should be defined after their test methods',
          'source' => 'DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest',
          'fixable' => FALSE,
        ],
      ]
    );
  }

}
