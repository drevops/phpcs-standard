<?php

declare(strict_types=1);

namespace DrevOps\Sniffs\TestingPractices;

use DrevOps\Helpers\DataProviderFinder;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Enforces that data provider method names match test method names.
 *
 * This sniff ensures that data provider methods have names that match the
 * test methods they serve. The provider name must end with the exact test
 * name (after removing "test" prefix).
 *
 * Examples:
 * - testUserLogin -> must use provider ending with "UserLogin"
 * - dataProviderUserLogin ✓
 * - providerUserLogin ✓
 * - userLogin ✓
 * - dataProviderUserLoginCases ✗ (has suffix)
 * - dataProviderLogin ✗ (partial match).
 */
class DataProviderMatchesTestNameSniff implements Sniff {

  /**
   * Error code for invalid provider name.
   */
  private const string CODE_INVALID_PROVIDER_NAME = 'InvalidProviderName';

  /**
   * {@inheritdoc}
   */
  public function register(): array {
    return [T_FUNCTION];
  }

  /**
   * {@inheritdoc}
   */
  public function process(File $phpcsFile, $stackPtr): void {
    if (!$this->isTestClass($phpcsFile, $stackPtr)) {
      return;
    }

    $method_name_ptr = $phpcsFile->findNext(T_STRING, $stackPtr + 1, $stackPtr + 3);
    // @codeCoverageIgnoreStart
    if ($method_name_ptr === FALSE) {
      return;
    }
    // @codeCoverageIgnoreEnd
    $method_name = $phpcsFile->getTokens()[$method_name_ptr]['content'];

    if (!$this->isTestMethod($method_name)) {
      return;
    }

    $test_name = $this->extractTestName($method_name);

    $provider_names = array_unique((new DataProviderFinder())->find($phpcsFile, $stackPtr));

    foreach ($provider_names as $provider_name) {
      if ($this->providerMatchesTest($provider_name, $test_name)) {
        continue;
      }

      $error = 'Data provider method "%s" does not match test method "%s". Expected provider name to end with "%s"';
      $data = [$this->toPrintable($provider_name), $method_name, $test_name];
      $phpcsFile->addError($error, $method_name_ptr, self::CODE_INVALID_PROVIDER_NAME, $data);
    }
  }

  /**
   * Determines if the current file contains a test class.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the current token.
   *
   * @return bool
   *   TRUE if the file contains a test class, FALSE otherwise.
   */
  private function isTestClass(File $phpcs_file, int $stack_ptr): bool {
    $tokens = $phpcs_file->getTokens();

    $class_ptr = $phpcs_file->findPrevious(T_CLASS, $stack_ptr);
    if ($class_ptr === FALSE) {
      return FALSE;
    }

    $class_name_ptr = $phpcs_file->findNext(T_STRING, $class_ptr + 1, $class_ptr + 3);
    // @codeCoverageIgnoreStart
    if ($class_name_ptr === FALSE) {
      return FALSE;
    }
    // @codeCoverageIgnoreEnd
    $class_name = $tokens[$class_name_ptr]['content'];

    if (preg_match('/Test(Case)?$/', $class_name) === 1) {
      return TRUE;
    }

    // @codeCoverageIgnoreStart
    $extends_ptr = $phpcs_file->findNext(T_EXTENDS, $class_ptr + 1, $tokens[$class_ptr]['scope_opener']);
    if ($extends_ptr !== FALSE) {
      $parent_class_ptr = $phpcs_file->findNext(T_STRING, $extends_ptr + 1, $tokens[$class_ptr]['scope_opener']);
      if ($parent_class_ptr !== FALSE) {
        $parent_class = $tokens[$parent_class_ptr]['content'];
        if (preg_match('/TestCase$/', $parent_class) === 1) {
          return TRUE;
        }
      }
    }

    return FALSE;
    // @codeCoverageIgnoreEnd
  }

  /**
   * Checks if a method is a test method.
   *
   * @param string $method_name
   *   The method name to check.
   *
   * @return bool
   *   TRUE if the method is a test method, FALSE otherwise.
   */
  private function isTestMethod(string $method_name): bool {
    return preg_match('/^test[A-Z]/', $method_name) === 1;
  }

  /**
   * Extracts the test name from a test method name.
   *
   * @param string $method_name
   *   The test method name (e.g., "testUserLogin").
   *
   * @return string
   *   The test name without "test" prefix (e.g., "UserLogin").
   */
  private function extractTestName(string $method_name): string {
    return substr($method_name, 4);
  }

  /**
   * Replaces the characters that a log or a terminal could interpret.
   *
   * @param string $text
   *   The text from the checked file.
   *
   * @return string
   *   The text with control characters, '#' and square brackets replaced by
   *   '?'. A method name contains none of them.
   */
  private function toPrintable(string $text): string {
    return (string) preg_replace('/[\x00-\x1F\x7F#\[\]]|\xC2[\x80-\x9F]|(?<![\x80-\xFF])[\x80-\x9F]/', '?', $text);
  }

  /**
   * Checks if provider name matches test name.
   *
   * @param string $provider_name
   *   The provider method name.
   * @param string $test_name
   *   The test name (without "test" prefix).
   *
   * @return bool
   *   TRUE if provider ends with exact test name, FALSE otherwise.
   */
  private function providerMatchesTest(string $provider_name, string $test_name): bool {
    return str_ends_with($provider_name, $test_name);
  }

}
