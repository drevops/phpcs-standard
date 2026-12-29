<?php

declare(strict_types=1);

namespace DrevOps\Sniffs\TestingPractices;

use DrevOps\Helpers\ClassLikeParser;
use DrevOps\Helpers\DataProviderFinder;
use DrevOps\Helpers\TestClassDetector;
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
   * Cache of data provider names found in the current token stream.
   *
   * @var array<int, string>
   */
  private array $dataProviders = [];

  /**
   * The names in the cache of data providers, as keys.
   *
   * @var array<string, bool>
   */
  protected array $providerNames = [];

  /**
   * The token stream that the cached data providers belong to.
   *
   * @var array{\PHP_CodeSniffer\Files\File, int, int}|null
   */
  protected ?array $source = NULL;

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
    if (!(new TestClassDetector())->isTestClass($phpcsFile, $stackPtr)) {
      return;
    }

    // The fixer re-tokenizes the same File object on every pass.
    $source = [$phpcsFile, $phpcsFile->fixer->loops, $phpcsFile->numTokens];

    if ($this->source !== $source) {
      $this->source = $source;
      $this->dataProviders = $this->findDataProviders($phpcsFile);
      $this->providerNames = array_fill_keys($this->dataProviders, TRUE);
    }

    $function_name_ptr = $phpcsFile->findNext(T_STRING, $stackPtr + 1, $stackPtr + 3);
    // @codeCoverageIgnoreStart
    // Anonymous functions/closures don't have names. This is defensive code
    // for such cases and malformed token streams.
    if ($function_name_ptr === FALSE) {
      return;
    }
    // @codeCoverageIgnoreEnd
    $function_name = $phpcsFile->getTokens()[$function_name_ptr]['content'];

    if (!isset($this->providerNames[$function_name])) {
      return;
    }

    if ($this->hasCorrectPrefix($function_name)) {
      return;
    }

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
   * Finds the data providers that the functions of a file name.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   *
   * @return array<int, string>
   *   Provider method names keyed by the position of the token that holds the
   *   name.
   */
  private function findDataProviders(File $phpcs_file): array {
    $finder = new DataProviderFinder();
    $providers = [];

    foreach ($phpcs_file->getTokens() as $ptr => $token) {
      if ($token['code'] === T_FUNCTION) {
        $providers += $finder->find($phpcs_file, $ptr);
      }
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
    $name = $current_name;
    $common_prefixes = ['provider', 'provide', 'data', 'get'];

    foreach ($common_prefixes as $common_prefix) {
      if (str_starts_with(strtolower($name), $common_prefix)) {
        $name = substr($name, strlen($common_prefix));
        if ($name !== '' && ctype_upper($name[0])) {
          $name = lcfirst($name);
        }
        break;
      }
    }

    if (empty($name)) {
      $name = $current_name;
    }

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
    $class_ptr = $this->findClassLike($phpcs_file, $name_ptr) ?? 0;
    $finder = new DataProviderFinder();
    $renames = [];
    $declaring = [];
    $referencing = [];

    foreach ($phpcs_file->getTokens() as $ptr => $token) {
      if (($token['code'] === T_FUNCTION && $finder->hasUnknownName($phpcs_file, $ptr)) || $this->isAttributeAlias($phpcs_file, $ptr)) {
        return NULL;
      }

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
      elseif ($this->isProviderAnnotation($phpcs_file, $ptr, $old_name) || $this->isProviderAttribute($phpcs_file, $ptr, $old_name)) {
        $referencing[$token_class_ptr] = TRUE;
        $renames += $is_own ? [$ptr => str_ireplace($old_name, $new_name, $token['content'])] : [];
      }
      elseif ($this->isReference($phpcs_file, $ptr, $old_name)) {
        // Such a reference can reach the renamed method from any class.
        if (!$this->isOwnCall($phpcs_file, $ptr)) {
          return NULL;
        }

        if ($is_own) {
          $renames[$ptr] = $new_name;
        }
        else {
          $referencing[$token_class_ptr] = TRUE;
        }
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

    return $method_name !== $old_name && isset($this->providerNames[$method_name]) && !$this->hasCorrectPrefix($method_name) && strcasecmp($this->suggestName($method_name), $new_name) === 0;
  }

  /**
   * Checks if a token gives the imported DataProvider attribute an alias.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token.
   *
   * @return bool
   *   TRUE for the 'as' keyword after a name that ends with 'DataProvider'.
   */
  protected function isAttributeAlias(File $phpcs_file, int $ptr): bool {
    $tokens = $phpcs_file->getTokens();

    if ($tokens[$ptr]['code'] !== T_AS) {
      return FALSE;
    }

    $name_ptr = (int) $phpcs_file->findPrevious(ClassLikeParser::EMPTY_TOKENS, $ptr - 1, NULL, TRUE);

    return preg_match('/(^|\\\\)DataProvider$/i', $tokens[$name_ptr]['content']) === 1;
  }

  /**
   * Checks if a token is the method name in a data provider attribute.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token.
   * @param string $name
   *   The method name.
   *
   * @return bool
   *   TRUE if the attribute names the method, FALSE otherwise.
   */
  protected function isProviderAttribute(File $phpcs_file, int $ptr, string $name): bool {
    return $phpcs_file->getTokens()[$ptr]['code'] === T_CONSTANT_ENCAPSED_STRING && strcasecmp($this->dataProviders[$ptr] ?? '', $name) === 0;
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

    return $tokens[$ptr]['code'] === T_DOC_COMMENT_STRING && strcasecmp(trim($tokens[$ptr]['content']), $name) === 0 && $this->followsProviderTag($phpcs_file, $ptr);
  }

  /**
   * Checks if a docblock string follows a '@dataProvider' tag.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the string.
   *
   * @return bool
   *   TRUE if the string is the value of the tag, FALSE otherwise.
   */
  protected function followsProviderTag(File $phpcs_file, int $ptr): bool {
    $tag_ptr = $phpcs_file->findPrevious(T_DOC_COMMENT_TAG, $ptr - 1, $ptr - 3);

    return $tag_ptr !== FALSE && $phpcs_file->getTokens()[$tag_ptr]['content'] === '@dataProvider';
  }

  /**
   * Checks if a token can refer to a method by its name.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token.
   * @param string $name
   *   The method name.
   *
   * @return bool
   *   TRUE for a string with the method name, for a method call and for a
   *   '@dataProvider' annotation that contains the method name.
   */
  private function isReference(File $phpcs_file, int $ptr, string $name): bool {
    $tokens = $phpcs_file->getTokens();

    if ($tokens[$ptr]['code'] === T_CONSTANT_ENCAPSED_STRING) {
      return strcasecmp(trim($tokens[$ptr]['content'], '\'"'), $name) === 0;
    }

    if ($tokens[$ptr]['code'] === T_DOC_COMMENT_STRING) {
      return preg_match('/(?<![\w\x80-\xff])' . preg_quote($name, '/') . '(?![\w\x80-\xff])/i', $tokens[$ptr]['content']) === 1
        && ($this->followsProviderTag($phpcs_file, $ptr) || str_contains($tokens[$ptr]['content'], '@dataProvider'));
    }

    if (strcasecmp($tokens[$ptr]['content'], $name) !== 0) {
      return FALSE;
    }

    $next_ptr = $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $ptr + 1, NULL, TRUE);
    $prev_ptr = $phpcs_file->findPrevious(ClassLikeParser::EMPTY_TOKENS, $ptr - 1, NULL, TRUE);

    return $next_ptr !== FALSE
      && $tokens[$next_ptr]['code'] === T_OPEN_PARENTHESIS
      && in_array($tokens[$prev_ptr]['code'], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], TRUE);
  }

  /**
   * Checks if a reference to a method is a call on the class that contains it.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token that refers to the method.
   *
   * @return bool
   *   TRUE for a call on '$this', 'self' or 'static', FALSE for any other
   *   reference.
   */
  protected function isOwnCall(File $phpcs_file, int $ptr): bool {
    $tokens = $phpcs_file->getTokens();

    if ($tokens[$ptr]['code'] !== T_STRING) {
      return FALSE;
    }

    $operator_ptr = (int) $phpcs_file->findPrevious(ClassLikeParser::EMPTY_TOKENS, $ptr - 1, NULL, TRUE);
    $owner_ptr = (int) $phpcs_file->findPrevious(ClassLikeParser::EMPTY_TOKENS, $operator_ptr - 1, NULL, TRUE);

    return in_array(strtolower($tokens[$owner_ptr]['content']), ['$this', 'self', 'static'], TRUE);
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
