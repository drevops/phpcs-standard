<?php

declare(strict_types=1);

namespace DrevOps\Helpers;

use PHP_CodeSniffer\Files\File;

/**
 * Detects test classes by their name and the name of their parent class.
 */
final class TestClassDetector {

  /**
   * Checks if a class, or the innermost named class around a token, is a test.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the class token or of a token in the class body.
   *
   * @return bool
   *   TRUE if the class name ends with 'Test' or 'TestCase', or the name of
   *   the parent class, as written, ends with 'TestCase'. Imports are not
   *   resolved. FALSE for any other class, and outside of a class.
   */
  public function isTestClass(File $phpcs_file, int $ptr): bool {
    $class_ptr = $phpcs_file->getTokens()[$ptr]['code'] === T_CLASS ? $ptr : $phpcs_file->getCondition($ptr, T_CLASS, FALSE);

    if ($class_ptr === FALSE) {
      return FALSE;
    }

    if (preg_match('/Test(Case)?$/', (string) $phpcs_file->getDeclarationName($class_ptr)) === 1) {
      return TRUE;
    }

    $parent_names = (new ClassLikeParser())->readExtendedNames($phpcs_file, $class_ptr);

    return str_ends_with($parent_names[0] ?? '', 'TestCase');
  }

}
