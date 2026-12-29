<?php

declare(strict_types=1);

namespace DrevOps\Helpers;

use PHP_CodeSniffer\Files\File;

/**
 * Detects test classes by their name and the name of their parent class.
 */
final class TestClassDetector {

  /**
   * Checks if the nearest class at or before a position is a test class.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the class token or of a token after it.
   *
   * @return bool
   *   TRUE if the class name ends with 'Test' or 'TestCase', or the name of
   *   the parent class, as written, ends with 'TestCase'. Imports are not
   *   resolved. FALSE for any other class, and without a class.
   */
  public function isTestClass(File $phpcs_file, int $ptr): bool {
    $class_ptr = $phpcs_file->findPrevious(T_CLASS, $ptr);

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
