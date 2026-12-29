<?php

declare(strict_types=1);

namespace DrevOps\Helpers;

use PHP_CodeSniffer\Files\File;

/**
 * Reads class-like declarations and their ancestors from a token stream.
 *
 * Names are assembled from token content because PHP_CodeSniffer 3 splits a
 * qualified name into T_STRING and T_NS_SEPARATOR tokens while
 * PHP_CodeSniffer 4 emits a single T_NAME_* token.
 */
final class ClassLikeParser {

  /**
   * Tokens that open a class-like declaration.
   */
  public const array CLASS_LIKE_TOKENS = [T_CLASS, T_ANON_CLASS, T_INTERFACE, T_TRAIT, T_ENUM];

  /**
   * Tokens without a meaning for the code.
   *
   * PHP_CodeSniffer 3 and 4 have no common name for this list.
   */
  public const array EMPTY_TOKENS = [
    T_WHITESPACE,
    T_COMMENT,
    T_DOC_COMMENT_OPEN_TAG,
    T_DOC_COMMENT_CLOSE_TAG,
    T_DOC_COMMENT_WHITESPACE,
    T_DOC_COMMENT_STAR,
    T_DOC_COMMENT_STRING,
    T_DOC_COMMENT_TAG,
    T_PHPCS_ENABLE,
    T_PHPCS_DISABLE,
    T_PHPCS_SET,
    T_PHPCS_IGNORE,
    T_PHPCS_IGNORE_FILE,
  ];

  /**
   * Tokens that form a class name.
   *
   * T_NAMESPACE covers the 'namespace\' prefix of a relative name, which
   * PHP_CodeSniffer 3 emits as a separate token.
   */
  public const array NAME_TOKENS = [
    T_STRING,
    T_NS_SEPARATOR,
    T_NAME_QUALIFIED,
    T_NAME_FULLY_QUALIFIED,
    T_NAME_RELATIVE,
    T_NAMESPACE,
  ];

  /**
   * The names in effect before the first namespace declaration and import.
   */
  protected const array GLOBAL_CONTEXT = ['namespace' => '', 'classes' => [], 'functions' => []];

  /**
   * Parses the class-like declarations of a file.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file to parse.
   *
   * @return array<int, \DrevOps\Helpers\ClassLikeDeclaration>
   *   Declarations keyed by the position of the declaring token.
   */
  public function parse(File $phpcs_file): array {
    $tokens = $phpcs_file->getTokens();
    $context = self::GLOBAL_CONTEXT;
    $declarations = [];

    for ($ptr = 0; $ptr < $phpcs_file->numTokens; $ptr++) {
      $token = $tokens[$ptr];

      if (in_array($token['code'], self::CLASS_LIKE_TOKENS, TRUE) && isset($token['scope_opener'], $token['scope_closer'])) {
        $declarations[$ptr] = $this->readDeclaration($phpcs_file, $ptr, $context['namespace'], $context['classes']);
      }

      $context = $this->updateContext($phpcs_file, $ptr, $context);
    }

    return $declarations;
  }

  /**
   * Resolves a class name used at a position.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being parsed.
   * @param int $ptr
   *   The position where the name is used.
   * @param string $name
   *   The class name as written.
   *
   * @return string
   *   The fully qualified name without a leading backslash.
   */
  public function resolveClassNameAt(File $phpcs_file, int $ptr, string $name): string {
    $context = $this->readContext($phpcs_file, $ptr);

    return $this->resolveName($name, $context['namespace'], $context['classes']);
  }

  /**
   * Resolves a function name used at a position.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being parsed.
   * @param int $ptr
   *   The position where the name is used.
   * @param string $name
   *   The function name as written.
   *
   * @return non-empty-list<string>
   *   The fully qualified names without a leading backslash, in the order in
   *   which PHP looks them up. An unqualified name in a namespace has 2.
   */
  public function resolveFunctionNamesAt(File $phpcs_file, int $ptr, string $name): array {
    $context = $this->readContext($phpcs_file, $ptr);

    // Class imports apply to the first segment of a qualified function name.
    if (str_contains($name, '\\')) {
      return [$this->resolveName($name, $context['namespace'], $context['classes'])];
    }

    if (isset($context['functions'][strtolower($name)])) {
      return [$context['functions'][strtolower($name)]];
    }

    return $context['namespace'] === '' ? [$name] : [$context['namespace'] . '\\' . $name, $name];
  }

  /**
   * Reads the namespace and the imports in effect at a position.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being parsed.
   * @param int $end
   *   The position to stop reading at (exclusive).
   *
   * @return array{namespace: string, classes: array<string, string>, functions: array<string, string>}
   *   The namespace, and the imports keyed by lowercase alias.
   */
  protected function readContext(File $phpcs_file, int $end): array {
    $context = self::GLOBAL_CONTEXT;

    $ptr = $phpcs_file->findNext([T_NAMESPACE, T_USE], 0, $end);

    while ($ptr !== FALSE) {
      $context = $this->updateContext($phpcs_file, $ptr, $context);
      $ptr = $phpcs_file->findNext([T_NAMESPACE, T_USE], $ptr + 1, $end);
    }

    return $context;
  }

  /**
   * Applies a namespace declaration or an import to the names in effect.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being parsed.
   * @param int $ptr
   *   The position of any token.
   * @param array{namespace: string, classes: array<string, string>, functions: array<string, string>} $context
   *   The namespace and the imports in effect before the token.
   *
   * @return array{namespace: string, classes: array<string, string>, functions: array<string, string>}
   *   The namespace and the imports in effect after the token.
   */
  protected function updateContext(File $phpcs_file, int $ptr, array $context): array {
    $code = $phpcs_file->getTokens()[$ptr]['code'];

    if ($code === T_NAMESPACE && $this->isNamespaceDeclaration($phpcs_file, $ptr)) {
      return ['namespace' => $this->readNamespaceName($phpcs_file, $ptr)] + self::GLOBAL_CONTEXT;
    }

    if ($code === T_USE && $this->isImport($phpcs_file, $ptr)) {
      $context['classes'] = array_merge($context['classes'], $this->readImports($phpcs_file, $ptr));
      $context['functions'] = array_merge($context['functions'], $this->readImports($phpcs_file, $ptr, 'function'));
    }

    return $context;
  }

  /**
   * Reads the names in the 'extends' clause of a class-like.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being parsed.
   * @param int $class_ptr
   *   The position of the declaring token.
   *
   * @return list<string>
   *   The names as written. Only an interface can extend more than 1. Empty
   *   without a clause, and for a declaration without a body.
   */
  public function readExtendedNames(File $phpcs_file, int $class_ptr): array {
    $opener = $phpcs_file->getTokens()[$class_ptr]['scope_opener'] ?? NULL;

    if ($opener === NULL) {
      return [];
    }

    $extends_ptr = $phpcs_file->findNext(T_EXTENDS, $this->findHeaderStart($phpcs_file, $class_ptr), $opener);

    if ($extends_ptr === FALSE) {
      return [];
    }

    $implements_ptr = $phpcs_file->findNext(T_IMPLEMENTS, $extends_ptr, $opener);

    return $this->readNames($phpcs_file, $extends_ptr + 1, $implements_ptr === FALSE ? $opener : $implements_ptr);
  }

  /**
   * Finds the position from which to search for the clauses of a class-like.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being parsed.
   * @param int $class_ptr
   *   The position of the declaring token.
   *
   * @return int
   *   The end of the constructor arguments of an anonymous class, or the
   *   declaring token.
   */
  protected function findHeaderStart(File $phpcs_file, int $class_ptr): int {
    // Constructor arguments of an anonymous class can hold another anonymous
    // class with its own 'extends' keyword.
    return $phpcs_file->getTokens()[$class_ptr]['parenthesis_closer'] ?? $class_ptr;
  }

  /**
   * Checks if a T_NAMESPACE token declares a namespace.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being parsed.
   * @param int $namespace_ptr
   *   The position of the T_NAMESPACE token.
   *
   * @return bool
   *   TRUE for a declaration, FALSE for the prefix of a relative name.
   */
  protected function isNamespaceDeclaration(File $phpcs_file, int $namespace_ptr): bool {
    $tokens = $phpcs_file->getTokens();

    return ($tokens[$namespace_ptr + 1]['code'] ?? NULL) !== T_NS_SEPARATOR;
  }

  /**
   * Reads the name of a namespace declaration.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being parsed.
   * @param int $namespace_ptr
   *   The position of the T_NAMESPACE token.
   *
   * @return string
   *   The namespace name, or an empty string for the global namespace.
   */
  protected function readNamespaceName(File $phpcs_file, int $namespace_ptr): string {
    $end_ptr = $phpcs_file->findNext([T_SEMICOLON, T_OPEN_CURLY_BRACKET], $namespace_ptr + 1);
    $names = $this->readNames($phpcs_file, $namespace_ptr + 1, $end_ptr === FALSE ? $phpcs_file->numTokens : $end_ptr);

    return ltrim($names[0] ?? '', '\\');
  }

  /**
   * Checks if a T_USE token starts an import statement.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being parsed.
   * @param int $use_ptr
   *   The position of the T_USE token.
   *
   * @return bool
   *   TRUE for an import, FALSE for a trait use or a closure use clause.
   */
  protected function isImport(File $phpcs_file, int $use_ptr): bool {
    $tokens = $phpcs_file->getTokens();

    foreach ($tokens[$use_ptr]['conditions'] as $condition_code) {
      if ($condition_code !== T_NAMESPACE) {
        return FALSE;
      }
    }

    $next_ptr = $phpcs_file->findNext(self::EMPTY_TOKENS, $use_ptr + 1, NULL, TRUE);

    return $next_ptr !== FALSE && $tokens[$next_ptr]['code'] !== T_OPEN_PARENTHESIS;
  }

  /**
   * Reads the imports of 1 kind in an import statement.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being parsed.
   * @param int $use_ptr
   *   The position of the T_USE token.
   * @param string $kind
   *   The kind of the imports to read: 'class', 'function' or 'const'.
   *
   * @return array<string, string>
   *   Fully qualified names keyed by lowercase alias.
   */
  protected function readImports(File $phpcs_file, int $use_ptr, string $kind = 'class'): array {
    $tokens = $phpcs_file->getTokens();
    $end_ptr = $phpcs_file->findNext(T_SEMICOLON, $use_ptr + 1);

    if ($end_ptr === FALSE) {
      return [];
    }

    $imports = [];
    $prefix = '';
    $name = '';
    $alias = '';
    $is_alias = FALSE;
    $statement_kind = 'class';
    $entry_kind = 'class';
    $is_in_group = FALSE;

    for ($i = $use_ptr + 1; $i <= $end_ptr; $i++) {
      $code = $tokens[$i]['code'];

      if ($code === T_OPEN_USE_GROUP) {
        $prefix = $name;
        $name = '';
        $is_in_group = TRUE;
        continue;
      }

      if ($code === T_AS) {
        $is_alias = TRUE;
        continue;
      }

      if (in_array($code, [T_COMMA, T_CLOSE_USE_GROUP, T_SEMICOLON], TRUE)) {
        if ($name !== '' && $entry_kind === $kind) {
          $full_name = ltrim($prefix . $name, '\\');
          $imports[strtolower($alias === '' ? $this->getShortName($full_name) : $alias)] = $full_name;
        }

        $name = '';
        $alias = '';
        $is_alias = FALSE;
        $entry_kind = $statement_kind;
        continue;
      }

      if (!in_array($code, self::NAME_TOKENS, TRUE)) {
        continue;
      }

      if ($this->isImportKindKeyword($phpcs_file, $i, $name === '' && !$is_alias)) {
        $entry_kind = strtolower($tokens[$i]['content']);

        // A keyword before a group applies to every entry of the statement.
        if (!$is_in_group) {
          $statement_kind = $entry_kind;
        }

        continue;
      }

      if ($is_alias) {
        $alias .= $tokens[$i]['content'];
      }
      else {
        $name .= $tokens[$i]['content'];
      }
    }

    return $imports;
  }

  /**
   * Checks if a token is the 'function' or 'const' keyword of an import.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being parsed.
   * @param int $ptr
   *   The position of the token.
   * @param bool $is_entry_start
   *   Whether the token starts an import entry.
   *
   * @return bool
   *   TRUE if the token marks a function or constant import.
   */
  protected function isImportKindKeyword(File $phpcs_file, int $ptr, bool $is_entry_start): bool {
    $tokens = $phpcs_file->getTokens();

    if (!$is_entry_start || $tokens[$ptr]['code'] !== T_STRING) {
      return FALSE;
    }

    if (!in_array(strtolower($tokens[$ptr]['content']), ['function', 'const'], TRUE)) {
      return FALSE;
    }

    // PHP_CodeSniffer 3 splits a namespace segment named 'Function' into a
    // T_STRING followed by T_NS_SEPARATOR.
    return ($tokens[$ptr + 1]['code'] ?? NULL) !== T_NS_SEPARATOR;
  }

  /**
   * Reads a class-like declaration.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being parsed.
   * @param int $class_ptr
   *   The position of the declaring token.
   * @param string $namespace
   *   The namespace in effect.
   * @param array<string, string> $imports
   *   Fully qualified names keyed by lowercase alias.
   *
   * @return \DrevOps\Helpers\ClassLikeDeclaration
   *   The declaration.
   */
  protected function readDeclaration(File $phpcs_file, int $class_ptr, string $namespace, array $imports): ClassLikeDeclaration {
    $tokens = $phpcs_file->getTokens();
    $opener = $tokens[$class_ptr]['scope_opener'];
    $closer = $tokens[$class_ptr]['scope_closer'];

    $name = NULL;

    if ($tokens[$class_ptr]['code'] !== T_ANON_CLASS) {
      $short_name = (string) $phpcs_file->getDeclarationName($class_ptr);
      $name = $short_name === '' ? NULL : ltrim($namespace . '\\' . $short_name, '\\');
    }

    $ancestor_names = $this->readExtendedNames($phpcs_file, $class_ptr);
    $implements_ptr = $phpcs_file->findNext(T_IMPLEMENTS, $this->findHeaderStart($phpcs_file, $class_ptr), $opener);

    if ($implements_ptr !== FALSE) {
      $ancestor_names = array_merge($ancestor_names, $this->readNames($phpcs_file, $implements_ptr + 1, $opener));
    }

    $methods = [];

    for ($i = $opener + 1; $i < $closer; $i++) {
      if (array_key_last($tokens[$i]['conditions']) !== $class_ptr) {
        continue;
      }

      if ($tokens[$i]['code'] === T_USE) {
        $end_ptr = $phpcs_file->findNext([T_SEMICOLON, T_OPEN_CURLY_BRACKET], $i + 1, $closer);
        $ancestor_names = array_merge($ancestor_names, $this->readNames($phpcs_file, $i + 1, $end_ptr === FALSE ? $closer : $end_ptr));
      }
      elseif ($tokens[$i]['code'] === T_FUNCTION && $phpcs_file->getMethodProperties($i)['scope'] !== 'private') {
        $method_name = strtolower((string) $phpcs_file->getDeclarationName($i));
        $methods[$method_name] = array_column($phpcs_file->getMethodParameters($i), 'name');
      }
    }

    $ancestors = array_map(fn(string $ancestor_name): string => $this->resolveName($ancestor_name, $namespace, $imports), $ancestor_names);

    return new ClassLikeDeclaration($name, $ancestors, $methods);
  }

  /**
   * Reads comma-separated names between two positions.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being parsed.
   * @param int $start
   *   The position to start reading from.
   * @param int $end
   *   The position to stop reading at (exclusive).
   *
   * @return list<string>
   *   The names as written.
   */
  protected function readNames(File $phpcs_file, int $start, int $end): array {
    $tokens = $phpcs_file->getTokens();
    $names = [];
    $name = '';

    for ($i = $start; $i < $end; $i++) {
      if ($tokens[$i]['code'] === T_COMMA) {
        $names[] = $name;
        $name = '';
      }
      elseif (in_array($tokens[$i]['code'], self::NAME_TOKENS, TRUE)) {
        $name .= $tokens[$i]['content'];
      }
    }

    $names[] = $name;

    return array_values(array_filter($names, static fn(string $name): bool => $name !== ''));
  }

  /**
   * Resolves a class name against the namespace and imports in effect.
   *
   * @param string $name
   *   The class name as written.
   * @param string $namespace
   *   The namespace in effect.
   * @param array<string, string> $imports
   *   Fully qualified names keyed by lowercase alias.
   *
   * @return string
   *   The fully qualified name without a leading backslash.
   */
  protected function resolveName(string $name, string $namespace, array $imports): string {
    if (str_starts_with($name, '\\')) {
      return ltrim($name, '\\');
    }

    if (strncasecmp($name, 'namespace\\', 10) === 0) {
      return ltrim($namespace . '\\' . substr($name, 10), '\\');
    }

    $segments = explode('\\', $name, 2);
    $alias = strtolower($segments[0]);

    if (isset($imports[$alias])) {
      return $imports[$alias] . (isset($segments[1]) ? '\\' . $segments[1] : '');
    }

    return ltrim($namespace . '\\' . $name, '\\');
  }

  /**
   * Gets the last segment of a qualified name.
   *
   * @param string $name
   *   The qualified name.
   *
   * @return string
   *   The last segment.
   */
  public function getShortName(string $name): string {
    $position = strrpos($name, '\\');

    return $position === FALSE ? $name : substr($name, $position + 1);
  }

}
