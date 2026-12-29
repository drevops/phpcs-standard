<?php

declare(strict_types=1);

namespace DrevOps\Sniffs\TestingPractices;

use DrevOps\Helpers\DataProviderFinder;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Enforces ordering of data provider and test methods.
 *
 * This sniff ensures structural organization of test and data provider
 * methods in the file. Helper methods between tests and providers are allowed.
 *
 * Configuration:
 * - providerPosition: "after" (default) or "before"
 *
 * Examples (providerPosition="after"):
 * ✓ testUserLogin() then dataProviderUserLogin()
 * ✗ dataProviderUserLogin() then testUserLogin()
 *
 * Examples (providerPosition="before"):
 * ✓ dataProviderUserLogin() then testUserLogin()
 * ✗ testUserLogin() then dataProviderUserLogin().
 */
class DataProviderOrderSniff implements Sniff {

  /**
   * Expected position of data provider relative to test.
   *
   * @var string
   */
  public $providerPosition = 'after';

  /**
   * Error code for provider appearing before test.
   */
  private const string CODE_PROVIDER_BEFORE_TEST = 'ProviderBeforeTest';

  /**
   * Error code for provider appearing after test.
   */
  private const string CODE_PROVIDER_AFTER_TEST = 'ProviderAfterTest';

  /**
   * {@inheritdoc}
   */
  public function register(): array {
    return [T_CLASS];
  }

  /**
   * {@inheritdoc}
   */
  public function process(File $phpcsFile, $stackPtr): void {
    $tokens = $phpcsFile->getTokens();

    if (!$this->isTestClass($phpcsFile, $stackPtr)) {
      return;
    }

    $class_start = $tokens[$stackPtr]['scope_opener'] ?? NULL;
    $class_end = $tokens[$stackPtr]['scope_closer'] ?? NULL;

    // @codeCoverageIgnoreStart
    if ($class_start === NULL || $class_end === NULL) {
      return;
    }
    // @codeCoverageIgnoreEnd
    $tests = $this->findTestsAndProviders($phpcsFile, $class_start, $class_end);

    $providers = $this->findProviderMethods($phpcsFile, $class_start, $class_end);

    $this->validateOrder($phpcsFile, $tests, $providers);
  }

  /**
   * Determines if the current class is a test class.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the class token.
   *
   * @return bool
   *   TRUE if the class is a test class, FALSE otherwise.
   */
  private function isTestClass(File $phpcs_file, int $stack_ptr): bool {
    $tokens = $phpcs_file->getTokens();

    $class_name_ptr = $phpcs_file->findNext(T_STRING, $stack_ptr + 1, $stack_ptr + 3);
    // @codeCoverageIgnoreStart
    if ($class_name_ptr === FALSE) {
      return FALSE;
    }
    // @codeCoverageIgnoreEnd
    $class_name = $tokens[$class_name_ptr]['content'];

    if (preg_match('/Test(Case)?$/', $class_name) === 1) {
      return TRUE;
    }

    $extends_ptr = $phpcs_file->findNext(T_EXTENDS, $stack_ptr + 1, $tokens[$stack_ptr]['scope_opener']);
    if ($extends_ptr !== FALSE) {
      $parent_class_ptr = $phpcs_file->findNext(T_STRING, $extends_ptr + 1, $tokens[$stack_ptr]['scope_opener']);
      if ($parent_class_ptr !== FALSE) {
        $parent_class = $tokens[$parent_class_ptr]['content'];
        if (preg_match('/TestCase$/', $parent_class) === 1) {
          return TRUE;
        }
      }
    }

    return FALSE;
  }

  /**
   * Finds test methods and their data providers with line numbers.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $class_start
   *   The position of the class opening brace.
   * @param int $class_end
   *   The position of the class closing brace.
   *
   * @return list<array{test: string, provider: string, line: int}>
   *   An entry for each provider of each test, with the line of the test:
   *   [['test' => 'testName', 'provider' => 'providerName', 'line' => 123]].
   */
  private function findTestsAndProviders(File $phpcs_file, int $class_start, int $class_end): array {
    $tokens = $phpcs_file->getTokens();
    $tests = [];

    $function_ptr = $class_start;
    while (($function_ptr = $phpcs_file->findNext(T_FUNCTION, $function_ptr + 1, $class_end)) !== FALSE) {
      $method_name_ptr = $phpcs_file->findNext(T_STRING, $function_ptr + 1, $function_ptr + 3);
      // @codeCoverageIgnoreStart
      if ($method_name_ptr === FALSE) {
        continue;
      }
      // @codeCoverageIgnoreEnd
      $method_name = $tokens[$method_name_ptr]['content'];

      if (!preg_match('/^test[A-Z]/', $method_name)) {
        continue;
      }

      foreach ((new DataProviderFinder())->find($phpcs_file, $function_ptr) as $provider_name) {
        $tests[] = ['test' => $method_name, 'provider' => $provider_name, 'line' => $tokens[$method_name_ptr]['line']];
      }
    }

    return $tests;
  }

  /**
   * Finds all provider methods with line numbers.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $class_start
   *   The position of the class opening brace.
   * @param int $class_end
   *   The position of the class closing brace.
   *
   * @return array<string, int>
   *   Map of provider names to line numbers:
   *   ['providerName' => 456].
   */
  private function findProviderMethods(File $phpcs_file, int $class_start, int $class_end): array {
    $tokens = $phpcs_file->getTokens();
    $providers = [];

    $function_ptr = $class_start;
    while (($function_ptr = $phpcs_file->findNext(T_FUNCTION, $function_ptr + 1, $class_end)) !== FALSE) {
      $method_name_ptr = $phpcs_file->findNext(T_STRING, $function_ptr + 1, $function_ptr + 3);
      // @codeCoverageIgnoreStart
      if ($method_name_ptr === FALSE) {
        continue;
      }
      // @codeCoverageIgnoreEnd
      $method_name = $tokens[$method_name_ptr]['content'];

      $providers[$method_name] = $tokens[$method_name_ptr]['line'];
    }

    return $providers;
  }

  /**
   * Validates that providers appear after their tests.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param list<array{test: string, provider: string, line: int}> $tests
   *   An entry for each provider of each test, with the line of the test.
   * @param array<string, int> $providers
   *   Map of provider names to line numbers.
   */
  private function validateOrder(File $phpcs_file, array $tests, array $providers): void {
    $checked_providers = [];

    foreach ($tests as $test_info) {
      $test_name = $test_info['test'];
      $provider_name = $test_info['provider'];
      $test_line = $test_info['line'];

      // Skip if provider already checked (shared provider).
      if (isset($checked_providers[$provider_name])) {
        continue;
      }

      $checked_providers[$provider_name] = TRUE;

      // @codeCoverageIgnoreStart
      if (!isset($providers[$provider_name])) {
        continue;
      }
      // @codeCoverageIgnoreEnd
      $provider_line = $providers[$provider_name];

      $has_violation = FALSE;
      $error_code = '';
      $error_message = '';

      if ($this->providerPosition === 'after') {
        if ($provider_line < $test_line) {
          $has_violation = TRUE;
          $error_code = self::CODE_PROVIDER_BEFORE_TEST;
          $error_message = 'Data provider method "%s" (line %d) appears before test method "%s" (line %d). Providers should be defined after their test methods';
        }
      }
      // @codeCoverageIgnoreStart
      elseif ($this->providerPosition === 'before') {
        if ($provider_line > $test_line) {
          $has_violation = TRUE;
          $error_code = self::CODE_PROVIDER_AFTER_TEST;
          $error_message = 'Data provider method "%s" (line %d) appears after test method "%s" (line %d). Providers should be defined before their test methods';
        }
      }
      // @codeCoverageIgnoreEnd
      if ($has_violation) {
        $data = [$provider_name, $provider_line, $test_name, $test_line];

        $tokens = $phpcs_file->getTokens();
        $error_ptr = NULL;
        foreach ($tokens as $ptr => $token) {
          if ($token['line'] === $provider_line && $token['code'] === T_STRING) {
            $error_ptr = (int) $ptr;
            break;
          }
        }

        if ($error_ptr !== NULL) {
          $phpcs_file->addError($error_message, $error_ptr, $error_code, $data);
        }
      }
    }
  }

}
