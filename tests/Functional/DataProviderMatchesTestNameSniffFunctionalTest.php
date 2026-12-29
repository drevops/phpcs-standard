<?php

declare(strict_types=1);

namespace DrevOps\PhpcsStandard\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional integration test for DataProviderMatchesTestNameSniff.
 */
#[CoversNothing]
class DataProviderMatchesTestNameSniffFunctionalTest extends FunctionalTestCase {

  /**
   * {@inheritdoc}
   */
  protected string $sniffSource = 'DrevOps.TestingPractices.DataProviderMatchesTestName';

  #[Group('smoke')]
  public function testSmoke(): void {
    $this->runPhpcs(static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderMatchingValid.php');
  }

  /**
   * Tests that valid matching provider names pass.
   */
  public function testValidMatchingProvidersPass(): void {
    $this->runPhpcs(
      static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderMatchingValid.php',
      []
    );
  }

  /**
   * Tests that invalid non-matching provider names are detected.
   */
  public function testInvalidNonMatchingProvidersDetected(): void {
    $this->runPhpcs(
      static::$fixtures . DIRECTORY_SEPARATOR . 'DataProviderMatchingInvalid.php',
      [
        [
          'message' => 'Data provider method "dataProviderLogin" does not match test method "testUserLogin". Expected provider name to end with "UserLogin"',
          'source' => 'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderEmailValidationCases" does not match test method "testEmailValidation". Expected provider name to end with "EmailValidation"',
          'source' => 'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "providerAuth" does not match test method "testAuthenticationScenarios". Expected provider name to end with "AuthenticationScenarios"',
          'source' => 'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderPass" does not match test method "testPasswordValidation". Expected provider name to end with "PasswordValidation"',
          'source' => 'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "TokenGenerationCases" does not match test method "testTokenGeneration". Expected provider name to end with "TokenGeneration"',
          'source' => 'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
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
          'message' => 'Data provider method "dataProviderOwnOther" does not match test method "testOwn". Expected provider name to end with "Own"',
          'source' => 'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderLoginOther" does not match test method "testLogin". Expected provider name to end with "Login"',
          'source' => 'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderLogoutOther" does not match test method "testLogout". Expected provider name to end with "Logout"',
          'source' => 'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderResetOther" does not match test method "testReset". Expected provider name to end with "Reset"',
          'source' => 'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderQualifiedOther" does not match test method "testQualified". Expected provider name to end with "Qualified"',
          'source' => 'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "dataProviderPairOther" does not match test method "testPair". Expected provider name to end with "Pair"',
          'source' => 'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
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
          'message' => 'Data provider method "providerLoginOther" does not match test method "testLogin". Expected provider name to end with "Login"',
          'source' => 'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
          'fixable' => FALSE,
        ],
        [
          'message' => 'Data provider method "providerLogoutOther" does not match test method "testLogout". Expected provider name to end with "Logout"',
          'source' => 'DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName',
          'fixable' => FALSE,
        ],
      ]
    );
  }

}
