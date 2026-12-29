<?php

declare(strict_types=1);

namespace DrevOps\Helpers;

use PHP_CodeSniffer\Files\File;

/**
 * Recognises test classes for the data provider sniffs.
 */
final class TestClassDetector {

  /**
   * Checks whether the named class at the given token is a test class.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $class_ptr
   *   The position of the class token.
   *
   * @return bool
   *   TRUE if the class or its parent matches the test naming convention.
   */
  public static function isTestClass(File $phpcs_file, int $class_ptr): bool {
    $tokens = $phpcs_file->getTokens();

    $class_name_ptr = $phpcs_file->findNext(T_STRING, $class_ptr + 1, $class_ptr + 3);
    // @codeCoverageIgnoreStart
    if ($class_name_ptr === FALSE) {
      return FALSE;
    }
    // @codeCoverageIgnoreEnd
    if (preg_match('/Test(Case)?$/', $tokens[$class_name_ptr]['content']) === 1) {
      return TRUE;
    }

    $opener = $tokens[$class_ptr]['scope_opener'];
    $extends_ptr = $phpcs_file->findNext(T_EXTENDS, $class_ptr + 1, $opener);

    if ($extends_ptr === FALSE) {
      return FALSE;
    }

    // PHPCS 3 splits qualified names, while PHPCS 4 emits one T_NAME_* token.
    $implements_ptr = $phpcs_file->findNext(T_IMPLEMENTS, $extends_ptr + 1, $opener);
    $end = $implements_ptr === FALSE ? $opener : $implements_ptr;
    $parent_name = '';

    for ($ptr = $extends_ptr + 1; $ptr < $end; $ptr++) {
      if (in_array($tokens[$ptr]['code'], ClassLikeParser::NAME_TOKENS, TRUE)) {
        $parent_name .= $tokens[$ptr]['content'];
      }
    }

    return preg_match('/TestCase$/', $parent_name) === 1;
  }

}
