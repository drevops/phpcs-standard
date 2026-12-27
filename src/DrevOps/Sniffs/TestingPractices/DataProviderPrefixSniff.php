<?php

declare(strict_types=1);

namespace DrevOps\Sniffs\TestingPractices;

use DrevOps\Helpers\ClassLikeParser;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Enforces naming conventions for PHPUnit data provider methods.
 *
 * This sniff ensures that data provider methods start with a configurable
 * prefix (default: "dataProvider"). It renames a method together with its
 * references in the class, and reports the violation as not fixable when it
 * cannot rename all of them.
 */
class DataProviderPrefixSniff implements Sniff {

  /**
   * The prefix that data provider methods should start with.
   *
   * @var string
   */
  public $prefix = 'dataProvider';

  /**
   * Error code for invalid prefix violations.
   */
  private const string CODE_INVALID_PREFIX = 'InvalidPrefix';

  /**
   * Cache of data providers found in the current file.
   *
   * @var array<string, bool>
   */
  private array $dataProviders = [];

  /**
   * Whether the data providers have been cached for the current file.
   */
  private bool $dataProvidersCached = FALSE;

  /**
   * The file currently being processed.
   */
  private ?File $currentFile = NULL;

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
    // Reset cache if processing a new file.
    if ($this->currentFile !== $phpcsFile) {
      $this->currentFile = $phpcsFile;
      $this->dataProvidersCached = FALSE;
      $this->dataProviders = [];
    }

    // Skip if not in a test class.
    if (!$this->isTestClass($phpcsFile, $stackPtr)) {
      return;
    }

    // Build cache of data providers on first function.
    if (!$this->dataProvidersCached) {
      $this->dataProviders = $this->findDataProviders($phpcsFile);
      $this->dataProvidersCached = TRUE;
    }

    // Get the function name.
    $function_name_ptr = $phpcsFile->findNext(T_STRING, $stackPtr + 1, $stackPtr + 3);
    // @codeCoverageIgnoreStart
    // Anonymous functions/closures don't have names. This is defensive code
    // for such cases and malformed token streams.
    if ($function_name_ptr === FALSE) {
      return;
    }
    // @codeCoverageIgnoreEnd
    $function_name = $phpcsFile->getTokens()[$function_name_ptr]['content'];

    // Check if this method is a data provider.
    if (!isset($this->dataProviders[$function_name])) {
      return;
    }

    // Check if the name starts with the correct prefix.
    if ($this->hasCorrectPrefix($function_name)) {
      return;
    }

    // Suggest a new name.
    $suggested_name = $this->suggestName($function_name);

    $error = 'Data provider method "%s" should start with prefix "%s", suggested name: "%s"';
    $data = [$function_name, $this->prefix, $suggested_name];

    $renames = $this->findRenames($phpcsFile, $function_name_ptr, $function_name, $suggested_name);

    // A partial or colliding rename breaks the test class.
    if ($renames === NULL) {
      $phpcsFile->addError($error, $function_name_ptr, self::CODE_INVALID_PREFIX, $data);

      return;
    }

    $fix = $phpcsFile->addFixableError($error, $function_name_ptr, self::CODE_INVALID_PREFIX, $data);

    // @codeCoverageIgnoreStart
    if ($fix === TRUE) {
      $this->applyRenames($phpcsFile, $renames);
    }
    // @codeCoverageIgnoreEnd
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

    // Find the class token.
    $class_ptr = $phpcs_file->findPrevious(T_CLASS, $stack_ptr);
    if ($class_ptr === FALSE) {
      return FALSE;
    }

    // Get the class name.
    $class_name_ptr = $phpcs_file->findNext(T_STRING, $class_ptr + 1, $class_ptr + 3);
    // @codeCoverageIgnoreStart
    // PHPCS always sets class names for valid class tokens. This check is
    // defensive code for malformed token streams.
    if ($class_name_ptr === FALSE) {
      return FALSE;
    }
    // @codeCoverageIgnoreEnd
    $class_name = $tokens[$class_name_ptr]['content'];

    // Check if class name ends with Test or TestCase.
    if (preg_match('/Test(Case)?$/', $class_name) === 1) {
      return TRUE;
    }

    // Check if class extends TestCase or similar.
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
  }

  /**
   * Extracts all data provider method names from @dataProvider annotations.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   *
   * @return array<string, bool>
   *   Array of data provider method names as keys.
   */
  private function findDataProviders(File $phpcs_file): array {
    $tokens = $phpcs_file->getTokens();
    $providers = [];

    // Search for @dataProvider annotations in doc comments.
    for ($i = 0; $i < $phpcs_file->numTokens; $i++) {
      if ($tokens[$i]['code'] !== T_DOC_COMMENT_TAG) {
        continue;
      }

      if ($tokens[$i]['content'] !== '@dataProvider') {
        continue;
      }

      // Find the method name after the tag.
      $string_ptr = $phpcs_file->findNext(T_DOC_COMMENT_STRING, $i + 1, $i + 3);
      if ($string_ptr === FALSE) {
        continue;
      }

      $method_name = trim($tokens[$string_ptr]['content']);

      // Handle method names that might include class references.
      // E.g., "ClassName::methodName" - we only want "methodName".
      if (str_contains($method_name, '::')) {
        continue;
      }

      $providers[$method_name] = TRUE;
    }

    return $providers;
  }

  /**
   * Checks if a method name has the correct prefix.
   *
   * @param string $method_name
   *   The method name to check.
   *
   * @return bool
   *   TRUE if the name starts with the correct prefix, FALSE otherwise.
   */
  private function hasCorrectPrefix(string $method_name): bool {
    return str_starts_with($method_name, $this->prefix);
  }

  /**
   * Suggests a new name for a data provider method.
   *
   * @param string $current_name
   *   The current method name.
   *
   * @return string
   *   The suggested method name with the correct prefix.
   */
  private function suggestName(string $current_name): string {
    // Remove common prefixes.
    $name = $current_name;
    $common_prefixes = ['provider', 'provide', 'data', 'get'];

    foreach ($common_prefixes as $common_prefix) {
      if (str_starts_with(strtolower($name), $common_prefix)) {
        $name = substr($name, strlen($common_prefix));
        // Lowercase the first character if it's now uppercase.
        if ($name !== '' && ctype_upper($name[0])) {
          $name = lcfirst($name);
        }
        break;
      }
    }

    // Ensure we have a name after the prefix.
    if (empty($name)) {
      $name = $current_name;
    }

    // Add the configured prefix.
    return $this->prefix . ucfirst($name);
  }

  /**
   * Finds the token replacements that rename a data provider in its class.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $name_ptr
   *   The position of the name in the declaration of the data provider.
   * @param string $old_name
   *   The old method name.
   * @param string $new_name
   *   The new method name.
   *
   * @return array<int, string>|null
   *   New token contents keyed by position, or NULL when the rename could
   *   leave a reference to the old name or duplicate another method.
   */
  private function findRenames(File $phpcs_file, int $name_ptr, string $old_name, string $new_name): ?array {
    $class_ptr = $this->findClassLike($phpcs_file, $name_ptr);

    if ($class_ptr === NULL) {
      return NULL;
    }

    $renames = [];
    $declaring = [];
    $referencing = [];

    foreach ($phpcs_file->getTokens() as $ptr => $token) {
      if (!in_array($token['code'], [T_STRING, T_CONSTANT_ENCAPSED_STRING, T_DOC_COMMENT_STRING], TRUE)) {
        continue;
      }

      $token_class_ptr = $this->findClassLike($phpcs_file, $ptr) ?? 0;
      $is_own = $token_class_ptr === $class_ptr;

      if ($this->isMethodName($phpcs_file, $ptr)) {
        if ($is_own && $ptr !== $name_ptr && $this->isRenamedTo($token['content'], $old_name, $new_name)) {
          return NULL;
        }

        if (strcasecmp($token['content'], $old_name) === 0) {
          $declaring[$token_class_ptr] = TRUE;
          $renames += $is_own ? [$ptr => $new_name] : [];
        }
      }
      elseif ($this->isProviderAnnotation($phpcs_file, $ptr, $old_name)) {
        $referencing[$token_class_ptr] = TRUE;
        $renames += $is_own ? [$ptr => str_replace($old_name, $new_name, $token['content'])] : [];
      }
      elseif ($this->isReference($phpcs_file, $ptr, $old_name)) {
        if (!$is_own) {
          $referencing[$token_class_ptr] = TRUE;

          continue;
        }

        $content = $this->renameReference($phpcs_file, $ptr, $new_name);

        if ($content === NULL) {
          return NULL;
        }

        $renames[$ptr] = $content;
      }
    }

    // A class that names the provider without declaring it uses an inherited
    // method, which can be the one being renamed.
    if (!isset($referencing[$class_ptr]) || array_diff_key($referencing, $declaring) !== []) {
      return NULL;
    }

    return $renames;
  }

  /**
   * Finds the innermost class-like that contains a token.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token.
   *
   * @return int|null
   *   The position of the class-like token, or NULL outside of a class-like.
   */
  private function findClassLike(File $phpcs_file, int $ptr): ?int {
    foreach (array_reverse($phpcs_file->getTokens()[$ptr]['conditions'], TRUE) as $condition_ptr => $condition_code) {
      if (in_array($condition_code, ClassLikeParser::CLASS_LIKE_TOKENS, TRUE)) {
        return $condition_ptr;
      }
    }

    return NULL;
  }

  /**
   * Checks if a token is the name in a method declaration.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token.
   *
   * @return bool
   *   TRUE if the token names a declared method, FALSE otherwise.
   */
  private function isMethodName(File $phpcs_file, int $ptr): bool {
    $tokens = $phpcs_file->getTokens();
    $prev_ptr = $phpcs_file->findPrevious([T_WHITESPACE, T_BITWISE_AND], $ptr - 1, NULL, TRUE);

    return $tokens[$ptr]['code'] === T_STRING
      && $prev_ptr !== FALSE
      && $tokens[$prev_ptr]['code'] === T_FUNCTION
      && in_array(end($tokens[$prev_ptr]['conditions']), ClassLikeParser::CLASS_LIKE_TOKENS, TRUE);
  }

  /**
   * Checks if another method has the new name before or after fixing.
   *
   * @param string $method_name
   *   The name of the other method.
   * @param string $old_name
   *   The old name of the data provider.
   * @param string $new_name
   *   The new name of the data provider.
   *
   * @return bool
   *   TRUE if the names collide, FALSE otherwise.
   */
  private function isRenamedTo(string $method_name, string $old_name, string $new_name): bool {
    if (strcasecmp($method_name, $new_name) === 0) {
      return TRUE;
    }

    return $method_name !== $old_name && isset($this->dataProviders[$method_name]) && !$this->hasCorrectPrefix($method_name) && strcasecmp($this->suggestName($method_name), $new_name) === 0;
  }

  /**
   * Checks if a token is the method name of a data provider annotation.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token.
   * @param string $name
   *   The method name.
   *
   * @return bool
   *   TRUE if the annotation names the method, FALSE otherwise.
   */
  private function isProviderAnnotation(File $phpcs_file, int $ptr, string $name): bool {
    $tokens = $phpcs_file->getTokens();

    if ($tokens[$ptr]['code'] !== T_DOC_COMMENT_STRING || trim($tokens[$ptr]['content']) !== $name) {
      return FALSE;
    }

    $tag_ptr = $phpcs_file->findPrevious(T_DOC_COMMENT_TAG, $ptr - 1, $ptr - 3);

    return $tag_ptr !== FALSE && $tokens[$tag_ptr]['content'] === '@dataProvider';
  }

  /**
   * Checks if a token can refer to a method outside of an annotation.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token.
   * @param string $name
   *   The method name.
   *
   * @return bool
   *   TRUE for a string with the method name and for a method call.
   */
  private function isReference(File $phpcs_file, int $ptr, string $name): bool {
    $tokens = $phpcs_file->getTokens();

    if ($tokens[$ptr]['code'] === T_CONSTANT_ENCAPSED_STRING) {
      return strcasecmp(trim($tokens[$ptr]['content'], '\'"'), $name) === 0;
    }

    if ($tokens[$ptr]['code'] !== T_STRING || strcasecmp($tokens[$ptr]['content'], $name) !== 0) {
      return FALSE;
    }

    $next_ptr = $phpcs_file->findNext(T_WHITESPACE, $ptr + 1, NULL, TRUE);
    $prev_ptr = $phpcs_file->findPrevious(T_WHITESPACE, $ptr - 1, NULL, TRUE);

    return $next_ptr !== FALSE
      && $tokens[$next_ptr]['code'] === T_OPEN_PARENTHESIS
      && in_array($tokens[$prev_ptr]['code'], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], TRUE);
  }

  /**
   * Renames a method in a token that refers to it.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token.
   * @param string $new_name
   *   The new method name.
   *
   * @return string|null
   *   The new content for a call on '$this', 'self' or 'static' and for the
   *   argument of a DataProvider attribute. NULL for any other reference.
   */
  private function renameReference(File $phpcs_file, int $ptr, string $new_name): ?string {
    $tokens = $phpcs_file->getTokens();
    $prev_ptr = $phpcs_file->findPrevious(T_WHITESPACE, $ptr - 1, NULL, TRUE);
    $owner_ptr = $phpcs_file->findPrevious(T_WHITESPACE, $prev_ptr - 1, NULL, TRUE);
    $owner = $owner_ptr === FALSE ? '' : $tokens[$owner_ptr]['content'];

    if ($tokens[$ptr]['code'] === T_STRING) {
      return in_array(strtolower($owner), ['$this', 'self', 'static'], TRUE) ? $new_name : NULL;
    }

    if (empty($tokens[$ptr]['nested_attributes']) || $tokens[$prev_ptr]['code'] !== T_OPEN_PARENTHESIS || preg_match('/(^|\\\\)DataProvider$/', $owner) !== 1) {
      return NULL;
    }

    $quote = $tokens[$ptr]['content'][0];

    return $quote . $new_name . $quote;
  }

  /**
   * Applies token replacements as a single change.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param array<int, string> $renames
   *   New token contents keyed by position.
   *
   * @codeCoverageIgnore
   */
  private function applyRenames(File $phpcs_file, array $renames): void {
    $phpcs_file->fixer->beginChangeset();

    foreach ($renames as $ptr => $content) {
      $phpcs_file->fixer->replaceToken($ptr, $content);
    }

    $phpcs_file->fixer->endChangeset();
  }

}
