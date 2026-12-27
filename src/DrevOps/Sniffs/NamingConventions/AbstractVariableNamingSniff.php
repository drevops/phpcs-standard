<?php

declare(strict_types=1);

namespace DrevOps\Sniffs\NamingConventions;

use DrevOps\Helpers\ClassLikeParser;
use DrevOps\Helpers\DrupalRootResolver;
use DrevOps\Helpers\InheritanceResolver;
use PHP_CodeSniffer\Exceptions\RuntimeException;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Abstract base class for variable naming convention sniffs.
 *
 * Provides shared functionality for validating and converting variable names
 * to either snake_case or camelCase format based on configuration.
 */
abstract class AbstractVariableNamingSniff implements Sniff {

  /**
   * Tokens that declare a function with its own parameters.
   */
  protected const array FUNCTION_TOKENS = [T_FUNCTION, T_CLOSURE, T_FN];

  /**
   * Functions that access the variables of the calling scope by name.
   */
  protected const array SCOPE_FUNCTIONS = ['compact', 'extract', 'get_defined_vars'];

  /**
   * Tokens before a name that make it a member or a declaration.
   */
  protected const array MEMBER_TOKENS = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION];

  /**
   * The naming convention to enforce.
   *
   * Valid values: 'snakeCase', 'camelCase'
   *
   * @var string
   */
  public $format = 'snakeCase';

  /**
   * The Drupal root for looking up ancestors in Drupal extension namespaces.
   *
   * Unset detects the root from the 'drupal/core' Composer package. A path
   * replaces the detected root, and a relative path resolves from the working
   * directory. FALSE turns the lookup off.
   *
   * @var string|bool|null
   */
  public $drupalRoot;

  /**
   * Reserved PHP variable names that should not be validated.
   *
   * @var array<string>
   */
  protected array $reservedVariables = [
    'this',
    'GLOBALS',
    '_SERVER',
    '_GET',
    '_POST',
    '_FILES',
    '_COOKIE',
    '_SESSION',
    '_REQUEST',
    '_ENV',
    'argv',
    'argc',
  ];

  /**
   * Resolves the parameter names that ancestors declare for a method.
   */
  protected ?InheritanceResolver $inheritanceResolver = NULL;

  /**
   * The file, fixer loop and token count that the cached renames belong to.
   *
   * @var array{\PHP_CodeSniffer\Files\File, int, int}|null
   */
  protected ?array $renamesSource = NULL;

  /**
   * Renames keyed by variable scope and name, or NULL for an unsafe rename.
   *
   * @var array<string, array<int, string>|null>
   */
  protected array $renames = [];

  /**
   * {@inheritdoc}
   */
  public function register(): array {
    return [T_VARIABLE];
  }

  /**
   * Check if a variable name is reserved.
   *
   * @param string $name
   *   Variable name (without $).
   *
   * @return bool
   *   TRUE if reserved, FALSE otherwise.
   */
  protected function isReserved(string $name): bool {
    return in_array($name, $this->reservedVariables, TRUE);
  }

  /**
   * Check if a variable name has a leading underscore.
   *
   * Variables with leading underscores (e.g., $_static_value) are typically
   * used as a naming convention for internal/special variables and should
   * be excluded from naming convention checks.
   *
   * @param string $name
   *   Variable name (without $).
   *
   * @return bool
   *   TRUE if has leading underscore, FALSE otherwise.
   */
  protected function hasLeadingUnderscore(string $name): bool {
    return str_starts_with($name, '_');
  }

  /**
   * Check if a variable name follows snake_case format.
   *
   * @param string $name
   *   Variable name (without $).
   *
   * @return bool
   *   TRUE if valid snake_case, FALSE otherwise.
   */
  protected function isSnakeCase(string $name): bool {
    return (bool) preg_match('/^[a-z][a-z0-9]*(_[a-z0-9]+)*$/', $name);
  }

  /**
   * Check if a variable name follows camelCase format.
   *
   * @param string $name
   *   Variable name (without $).
   *
   * @return bool
   *   TRUE if valid camelCase, FALSE otherwise.
   */
  protected function isCamelCase(string $name): bool {
    return (bool) preg_match('/^[a-z][a-zA-Z0-9]*$/', $name);
  }

  /**
   * Check if a variable name is valid for the configured format.
   *
   * @param string $name
   *   Variable name (without $).
   *
   * @return bool
   *   TRUE if valid for configured format, FALSE otherwise.
   */
  protected function isValidFormat(string $name): bool {
    return match ($this->format) {
      'snakeCase' => $this->isSnakeCase($name),
      'camelCase' => $this->isCamelCase($name),
      default => throw new \RuntimeException('Invalid format: ' . $this->format),
    };
  }

  /**
   * Convert a variable name to snake_case.
   *
   * @param string $name
   *   Variable name (without $).
   *
   * @return string
   *   Converted name in snake_case.
   */
  protected function toSnakeCase(string $name): string {
    // Remove leading underscores.
    $name = ltrim($name, '_');

    // Insert underscores before uppercase letters.
    // Run multiple times to handle consecutive capitals.
    do {
      $name = (string) preg_replace('/([a-zA-Z0-9])([A-Z])/', '$1_$2', $name, -1, $count);
    } while ($count > 0);

    // Lowercase everything.
    $name = strtolower($name);

    // Replace multiple consecutive underscores with single underscore.
    $name = (string) preg_replace('/_+/', '_', $name);

    return $name;
  }

  /**
   * Convert a variable name to camelCase.
   *
   * @param string $name
   *   Variable name (without $).
   *
   * @return string
   *   Converted name in camelCase.
   */
  protected function toCamelCase(string $name): string {
    // Remove leading underscores.
    $name = ltrim($name, '_');

    // Split on underscores and capitalize each part except the first.
    $parts = explode('_', $name);
    $first = strtolower(array_shift($parts));
    $rest = array_map(ucfirst(...), array_map(strtolower(...), $parts));

    return $first . implode('', $rest);
  }

  /**
   * Convert a variable name to the configured format.
   *
   * @param string $name
   *   Variable name (without $).
   *
   * @return string
   *   Converted name in the configured format.
   */
  protected function toFormat(string $name): string {
    return match ($this->format) {
      'snakeCase' => $this->toSnakeCase($name),
      'camelCase' => $this->toCamelCase($name),
      default => throw new \RuntimeException('Invalid format: ' . $this->format),
    };
  }

  /**
   * Get the variable names declared by a parameter list or a 'use' clause.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function, closure, arrow function or closure 'use'
   *   token.
   *
   * @return array<string>
   *   Array of parameter variable names (including $). Empty for a 'use'
   *   clause without parentheses.
   */
  protected function getParameterNames(File $phpcs_file, int $function_ptr): array {
    try {
      return array_column($phpcs_file->getMethodParameters($function_ptr), 'name');
    }
    catch (RuntimeException) {
      // PHP_CodeSniffer rejects a 'use' clause without parentheses, which
      // appears while the code is still being typed.
      return [];
    }
  }

  /**
   * Find the function whose parameter list contains a variable.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the variable token.
   *
   * @return int|false
   *   The position of the function, closure or arrow function token, or FALSE
   *   if the variable is not in a parameter list.
   */
  protected function findParameterListOwner(File $phpcs_file, int $stack_ptr): int|false {
    $tokens = $phpcs_file->getTokens();

    foreach (array_reverse(array_keys($tokens[$stack_ptr]['nested_parenthesis'] ?? [])) as $opener_ptr) {
      $owner_ptr = $tokens[$opener_ptr]['parenthesis_owner'] ?? NULL;

      if ($owner_ptr === NULL || !in_array($tokens[$owner_ptr]['code'], self::FUNCTION_TOKENS, TRUE)) {
        continue;
      }

      // A closure used as a default value or an attribute argument has its
      // body inside the list, so a token in that body is not a parameter.
      $scope_ptr = array_key_last($tokens[$stack_ptr]['conditions'] ?? []);

      return $scope_ptr !== NULL && $scope_ptr > $opener_ptr ? FALSE : $owner_ptr;
    }

    return FALSE;
  }

  /**
   * Find the innermost function whose body contains a token.
   *
   * Closures and arrow functions count as functions. A parameter list is not
   * part of a body, and neither is a class body nested in a function.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the token.
   *
   * @return int|false
   *   The position of the function, closure or arrow function token, or FALSE
   *   if the token is not in a function body.
   */
  protected function findEnclosingFunction(File $phpcs_file, int $stack_ptr): int|false {
    $tokens = $phpcs_file->getTokens();
    $function_ptr = FALSE;
    $scope_ptr = 0;

    // Conditions run from the outermost scope inwards, so the last function
    // or class-like wins.
    foreach ($tokens[$stack_ptr]['conditions'] ?? [] as $condition_ptr => $condition_code) {
      if (in_array($condition_code, self::FUNCTION_TOKENS, TRUE)) {
        $function_ptr = $condition_ptr;
        $scope_ptr = $condition_ptr;
      }
      elseif (in_array($condition_code, ClassLikeParser::CLASS_LIKE_TOKENS, TRUE)) {
        $function_ptr = FALSE;
        $scope_ptr = $condition_ptr;
      }
    }

    // PHP_CodeSniffer leaves arrow functions out of conditions, so look for
    // the innermost one inside that scope whose body contains the token.
    $arrow_ptr = $phpcs_file->findPrevious(T_FN, $stack_ptr - 1, $scope_ptr);

    while ($arrow_ptr !== FALSE) {
      if ($tokens[$arrow_ptr]['scope_opener'] < $stack_ptr && $tokens[$arrow_ptr]['scope_closer'] >= $stack_ptr) {
        return $arrow_ptr;
      }

      $arrow_ptr = $phpcs_file->findPrevious(T_FN, $arrow_ptr - 1, $scope_ptr);
    }

    return $function_ptr;
  }

  /**
   * Find the function that declares a variable as a parameter.
   *
   * A variable in a parameter list belongs to that list's function. A variable
   * in a body belongs to the innermost function that has it as a parameter.
   *
   * The lookup moves to the enclosing scope only through functions that
   * capture the variable: closures that list it in 'use', and arrow functions.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the variable token.
   *
   * @return int|false
   *   The position of the function, closure or arrow function token, or FALSE
   *   if the variable is not a parameter.
   */
  protected function findDeclaringFunction(File $phpcs_file, int $stack_ptr): int|false {
    $function_ptr = $this->findParameterListOwner($phpcs_file, $stack_ptr);

    if ($function_ptr !== FALSE) {
      return $function_ptr;
    }

    $var_name = $phpcs_file->getTokens()[$stack_ptr]['content'];
    $function_ptr = $this->findEnclosingFunction($phpcs_file, $stack_ptr);

    while ($function_ptr !== FALSE) {
      if (in_array($var_name, $this->getParameterNames($phpcs_file, $function_ptr), TRUE)) {
        return $function_ptr;
      }

      if (!$this->capturesVariable($phpcs_file, $function_ptr, $var_name)) {
        return FALSE;
      }

      $function_ptr = $this->findEnclosingFunction($phpcs_file, $function_ptr);
    }

    return FALSE;
  }

  /**
   * Check if a function takes a variable from the enclosing scope.
   *
   * Arrow functions capture every variable of the enclosing scope. Closures
   * capture the variables listed in their 'use' clause. Named functions and
   * methods capture nothing.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function, closure or arrow function token.
   * @param string $var_name
   *   The variable name (including $).
   *
   * @return bool
   *   TRUE if the variable comes from the enclosing scope, FALSE otherwise.
   */
  protected function capturesVariable(File $phpcs_file, int $function_ptr, string $var_name): bool {
    $tokens = $phpcs_file->getTokens();

    if ($tokens[$function_ptr]['code'] === T_FN) {
      return TRUE;
    }

    if ($tokens[$function_ptr]['code'] !== T_CLOSURE) {
      return FALSE;
    }

    $use_ptr = $phpcs_file->findNext(T_USE, $tokens[$function_ptr]['parenthesis_closer'] + 1, $tokens[$function_ptr]['scope_opener']);

    return $use_ptr !== FALSE && in_array($var_name, $this->getParameterNames($phpcs_file, $use_ptr), TRUE);
  }

  /**
   * Determine if a variable is a class or trait property.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the variable token.
   *
   * @return bool
   *   TRUE if property, FALSE otherwise.
   */
  protected function isProperty(File $phpcs_file, int $stack_ptr): bool {
    $conditions = $phpcs_file->getTokens()[$stack_ptr]['conditions'] ?? [];

    if (!in_array(end($conditions), ClassLikeParser::CLASS_LIKE_TOKENS, TRUE)) {
      return FALSE;
    }

    if ($this->findParameterListOwner($phpcs_file, $stack_ptr) !== FALSE) {
      return $this->isPromotedProperty($phpcs_file, $stack_ptr);
    }

    // Directly in a class body, only a constant value is not a property.
    $start_ptr = $phpcs_file->findPrevious([T_CONST, T_SEMICOLON, T_OPEN_CURLY_BRACKET, T_CLOSE_CURLY_BRACKET], $stack_ptr - 1);

    return $start_ptr !== FALSE && $phpcs_file->getTokens()[$start_ptr]['code'] !== T_CONST;
  }

  /**
   * Check if a variable is a static property access.
   *
   * Static properties are accessed with :: (T_DOUBLE_COLON) like:
   * - self::$property
   * - static::$property
   * - ClassName::$property.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the variable token.
   *
   * @return bool
   *   TRUE if static property access, FALSE otherwise.
   */
  protected function isStaticPropertyAccess(File $phpcs_file, int $stack_ptr): bool {
    $tokens = $phpcs_file->getTokens();

    // Find the previous non-whitespace token.
    $prev_token = $phpcs_file->findPrevious(T_WHITESPACE, $stack_ptr - 1, NULL, TRUE);

    if ($prev_token !== FALSE) {
      // If preceded by :: (T_DOUBLE_COLON), it's a static property access.
      return $tokens[$prev_token]['code'] === T_DOUBLE_COLON;
    }

    // @codeCoverageIgnoreStart
    // This is unreachable in valid PHP code - findPrevious() will always find
    // at least one token (e.g., T_OPEN_TAG, T_EQUAL) before any variable.
    // This return is defensive code for malformed token streams.
    return FALSE;
    // @codeCoverageIgnoreEnd
  }

  /**
   * Check if a variable is a promoted constructor property.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the variable token.
   *
   * @return bool
   *   TRUE if promoted property, FALSE otherwise.
   */
  protected function isPromotedProperty(File $phpcs_file, int $stack_ptr): bool {
    $function_ptr = $this->findParameterListOwner($phpcs_file, $stack_ptr);

    if ($function_ptr === FALSE) {
      return FALSE;
    }

    $visibilities = array_column($phpcs_file->getMethodParameters($function_ptr), 'property_visibility', 'token');

    return isset($visibilities[$stack_ptr]);
  }

  /**
   * Check if a variable is a function/method parameter.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the variable token.
   * @param bool $include_usage_in_body
   *   Whether a use of a parameter in a body counts as a parameter.
   *   TRUE: Consider both declaration and usage (for LocalVariableSniff).
   *   FALSE: Only check declaration in signature (for ParameterSniff).
   *
   * @return bool
   *   TRUE if parameter, FALSE otherwise.
   */
  protected function isParameter(File $phpcs_file, int $stack_ptr, bool $include_usage_in_body = FALSE): bool {
    // Check if preceded by visibility modifier (promoted property).
    if ($this->isPromotedProperty($phpcs_file, $stack_ptr)) {
      return FALSE;
    }

    if (!$include_usage_in_body) {
      return $this->findParameterListOwner($phpcs_file, $stack_ptr) !== FALSE;
    }

    return $this->findDeclaringFunction($phpcs_file, $stack_ptr) !== FALSE;
  }

  /**
   * Check if a variable is a parameter whose name an ancestor declares.
   *
   * A parameter is inherited when an extended class, an implemented or
   * extended interface, or a used trait declares the same method with a
   * parameter of the same name. Renamed and additional parameters are not
   * inherited. When no resolved ancestor declares the method and an ancestor
   * cannot be resolved, every parameter of the method counts as inherited.
   * Applies to the parameter in the signature and to its uses in the body,
   * including closures that import it and arrow functions that capture it.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the variable token.
   *
   * @return bool
   *   TRUE if inherited parameter, FALSE otherwise.
   */
  protected function isInheritedParameter(File $phpcs_file, int $stack_ptr): bool {
    $function_ptr = $this->findDeclaringFunction($phpcs_file, $stack_ptr);

    if ($function_ptr === FALSE) {
      return FALSE;
    }

    $this->inheritanceResolver ??= new InheritanceResolver(drupal_root: (new DrupalRootResolver())->resolve($this->drupalRoot));
    $inherited_names = $this->inheritanceResolver->getInheritedParameterNames($phpcs_file, $function_ptr);

    return $inherited_names === NULL || in_array($phpcs_file->getTokens()[$stack_ptr]['content'], $inherited_names, TRUE);
  }

  /**
   * Find the functions through which a name refers to the same variable.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the token that refers to the variable.
   * @param string $var_name
   *   The variable name (including $).
   *
   * @return non-empty-list<int>
   *   Function token positions from the innermost function to the one that
   *   owns the variable. The last position is 0 for the file scope.
   */
  protected function findVariableScope(File $phpcs_file, int $stack_ptr, string $var_name): array {
    $owner_ptr = $this->findParameterListOwner($phpcs_file, $stack_ptr);

    if ($owner_ptr !== FALSE) {
      return [$owner_ptr];
    }

    $scope = [];
    $function_ptr = $this->findEnclosingFunction($phpcs_file, $stack_ptr);

    while ($function_ptr !== FALSE) {
      $scope[] = $function_ptr;

      if (in_array($var_name, $this->getParameterNames($phpcs_file, $function_ptr), TRUE) || !$this->capturesVariable($phpcs_file, $function_ptr, $var_name)) {
        return $scope;
      }

      $function_ptr = $this->findEnclosingFunction($phpcs_file, $function_ptr);
    }

    $scope[] = 0;

    return $scope;
  }

  /**
   * Get the token replacements that rename a variable in its whole scope.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the variable token.
   * @param string $old_name
   *   The old variable name (without $).
   * @param string $new_name
   *   The new variable name (without $).
   *
   * @return array<int, string>|null
   *   New token contents keyed by position, or NULL when the rename could
   *   change what the code does.
   */
  protected function getRenames(File $phpcs_file, int $stack_ptr, string $old_name, string $new_name): ?array {
    // The fixer re-tokenizes the same File object on every pass.
    $source = [$phpcs_file, $phpcs_file->fixer->loops, $phpcs_file->numTokens];

    if ($this->renamesSource !== $source) {
      $this->renamesSource = $source;
      $this->renames = [];
    }

    $scope = $this->findVariableScope($phpcs_file, $stack_ptr, '$' . $old_name);
    $scope_ptr = end($scope);
    $key = $scope_ptr . ':' . $old_name;

    if (!array_key_exists($key, $this->renames)) {
      $this->renames[$key] = $this->isReserved($new_name) ? NULL : $this->findRenames($phpcs_file, $scope_ptr, $old_name, $new_name);
    }

    return $this->renames[$key];
  }

  /**
   * Find the token replacements that rename a variable in its whole scope.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $scope_ptr
   *   The position of the function that owns the variable, or 0 for the file
   *   scope.
   * @param string $old_name
   *   The old variable name (without $).
   * @param string $new_name
   *   The new variable name (without $).
   *
   * @return array<int, string>|null
   *   New token contents keyed by position, or NULL when the rename could
   *   change what the code does.
   */
  protected function findRenames(File $phpcs_file, int $scope_ptr, string $old_name, string $new_name): ?array {
    $var_name = '$' . $old_name;
    $renames = [];
    $functions = [];
    $collisions = [];

    foreach ($phpcs_file->getTokens() as $ptr => $token) {
      if ($token['code'] === T_VARIABLE && $token['content'] !== $var_name) {
        if ($this->isRenamedTo($token['content'], $new_name) && $this->isVariableUse($phpcs_file, $ptr)) {
          $collisions[] = $ptr;
        }

        continue;
      }

      $content = $this->renameInToken($phpcs_file, $ptr, $old_name, $new_name);
      $is_named = $content === NULL && $this->isAccessByName($phpcs_file, $ptr, $old_name);

      if ($content === NULL && !$is_named) {
        continue;
      }

      // A 'global' statement in any function refers to the file scope.
      if ($is_named && $scope_ptr === 0 && $token['code'] === T_GLOBAL) {
        return NULL;
      }

      $scope = $this->findVariableScope($phpcs_file, $ptr, $var_name);

      if (end($scope) !== $scope_ptr) {
        continue;
      }

      if ($content === NULL || $this->isAmbiguousInterpolation($phpcs_file, $ptr, $old_name)) {
        return NULL;
      }

      $renames[$ptr] = $content;
      $functions = array_merge($functions, $scope, $this->findImportingClosure($phpcs_file, $ptr));
    }

    foreach ($collisions as $ptr) {
      $scope = array_merge($this->findVariableScope($phpcs_file, $ptr, $phpcs_file->getTokens()[$ptr]['content']), $this->findImportingClosure($phpcs_file, $ptr));

      if (array_intersect($scope, $functions) !== []) {
        return NULL;
      }
    }

    return $renames;
  }

  /**
   * Check if a variable has a name or gets it from the fixer.
   *
   * @param string $var_name
   *   The variable name (including $).
   * @param string $new_name
   *   The name to compare with (without $).
   *
   * @return bool
   *   TRUE if the variable has the name before or after fixing.
   */
  protected function isRenamedTo(string $var_name, string $new_name): bool {
    $name = ltrim($var_name, '$');

    return $name === $new_name || (!$this->hasLeadingUnderscore($name) && $this->toFormat($name) === $new_name);
  }

  /**
   * Check if a variable token refers to a variable rather than a property.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the variable token.
   *
   * @return bool
   *   TRUE for a local variable or a parameter, FALSE for a property.
   */
  protected function isVariableUse(File $phpcs_file, int $stack_ptr): bool {
    if ($this->isStaticPropertyAccess($phpcs_file, $stack_ptr)) {
      // 'Name::$method()' calls the method named by a variable.
      $next_ptr = $phpcs_file->findNext([T_WHITESPACE, T_COMMENT], $stack_ptr + 1, NULL, TRUE);

      return $next_ptr !== FALSE && $phpcs_file->getTokens()[$next_ptr]['code'] === T_OPEN_PARENTHESIS;
    }

    return !$this->isProperty($phpcs_file, $stack_ptr) || $this->isPromotedProperty($phpcs_file, $stack_ptr);
  }

  /**
   * Rename a variable in a token.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token.
   * @param string $old_name
   *   The old variable name (without $).
   * @param string $new_name
   *   The new variable name (without $).
   *
   * @return string|null
   *   The new content, or NULL when the token does not contain the variable.
   */
  protected function renameInToken(File $phpcs_file, int $ptr, string $old_name, string $new_name): ?string {
    $token = $phpcs_file->getTokens()[$ptr];

    if ($token['code'] === T_VARIABLE) {
      return $this->isVariableUse($phpcs_file, $ptr) ? '$' . $new_name : NULL;
    }

    if ($token['code'] !== T_DOUBLE_QUOTED_STRING && $token['code'] !== T_HEREDOC) {
      return NULL;
    }

    // Matches '$name', '{$name' and '${name' unless the '$' is escaped.
    $pattern = '/(?<!\\\\)(?:\\\\\\\\)*\$\{?\K' . preg_quote($old_name, '/') . '(?![a-zA-Z0-9_\x80-\xff])/';
    $content = (string) preg_replace($pattern, $new_name, $token['content'], -1, $count);

    return $count > 0 ? $content : NULL;
  }

  /**
   * Check if an interpolated name could be something other than a variable.
   *
   * Within '{$...}' and '${...}', a name after '::' can be a static property,
   * and a name between single quotes is literal text.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token.
   * @param string $old_name
   *   The variable name (without $).
   *
   * @return bool
   *   TRUE if the name is ambiguous, FALSE otherwise.
   */
  protected function isAmbiguousInterpolation(File $phpcs_file, int $ptr, string $old_name): bool {
    $tokens = $phpcs_file->getTokens();
    $content = $tokens[$ptr]['content'];

    // A multiline string has 1 token per line.
    for ($i = $ptr - 1; $i >= 0 && $tokens[$i]['code'] === $tokens[$ptr]['code']; $i--) {
      $content = $tokens[$i]['content'] . $content;
    }

    $quoted = '\'(?:[^\'\\\\]|\\\\.)*';

    return preg_match('/(?:\{\$|\$\{)(?:[^{}\']|' . $quoted . '\')*?(?:::\s*|' . $quoted . ')\$' . preg_quote($old_name, '/') . '(?![a-zA-Z0-9_\x80-\xff])/s', $content) === 1;
  }

  /**
   * Check if a token accesses variables by a name that cannot be renamed.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token.
   * @param string $old_name
   *   The variable name (without $).
   *
   * @return bool
   *   TRUE for a 'global' statement that lists the variable, a variable
   *   variable, and a call of a scope function that can reach the variable.
   */
  protected function isAccessByName(File $phpcs_file, int $ptr, string $old_name): bool {
    $tokens = $phpcs_file->getTokens();

    if ($tokens[$ptr]['code'] === T_DOLLAR) {
      return TRUE;
    }

    if ($tokens[$ptr]['code'] === T_GLOBAL) {
      return $phpcs_file->findNext(T_VARIABLE, $ptr + 1, NULL, FALSE, '$' . $old_name, TRUE) !== FALSE;
    }

    if ($tokens[$ptr]['code'] !== T_STRING && $tokens[$ptr]['code'] !== T_NAME_FULLY_QUALIFIED) {
      return FALSE;
    }

    $function_name = strtolower(ltrim($tokens[$ptr]['content'], '\\'));

    if (!in_array($function_name, self::SCOPE_FUNCTIONS, TRUE)) {
      return FALSE;
    }

    $opener_ptr = $phpcs_file->findNext([T_WHITESPACE, T_COMMENT], $ptr + 1, NULL, TRUE);
    $prev_ptr = $phpcs_file->findPrevious([T_WHITESPACE, T_COMMENT], $ptr - 1, NULL, TRUE);

    if ($opener_ptr === FALSE || $tokens[$opener_ptr]['code'] !== T_OPEN_PARENTHESIS || in_array($tokens[$prev_ptr]['code'], self::MEMBER_TOKENS, TRUE)) {
      return FALSE;
    }

    if ($function_name !== 'compact') {
      return TRUE;
    }

    for ($i = $opener_ptr + 1; $i < ($tokens[$opener_ptr]['parenthesis_closer'] ?? $opener_ptr); $i++) {
      if ($tokens[$i]['code'] === T_VARIABLE || ($tokens[$i]['code'] === T_CONSTANT_ENCAPSED_STRING && trim($tokens[$i]['content'], '\'"') === $old_name)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Find the closure whose 'use' clause contains a token.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token.
   *
   * @return list<int>
   *   The position of the closure token, or an empty array.
   */
  protected function findImportingClosure(File $phpcs_file, int $ptr): array {
    $tokens = $phpcs_file->getTokens();
    $opener_ptr = array_key_last($tokens[$ptr]['nested_parenthesis'] ?? []);

    if ($opener_ptr === NULL) {
      return [];
    }

    $use_ptr = $phpcs_file->findPrevious([T_WHITESPACE, T_COMMENT], $opener_ptr - 1, NULL, TRUE);

    if ($use_ptr === FALSE || $tokens[$use_ptr]['code'] !== T_USE) {
      return [];
    }

    $closure_ptr = $phpcs_file->findPrevious(T_CLOSURE, $use_ptr - 1);

    return $closure_ptr === FALSE ? [] : [$closure_ptr];
  }

  /**
   * Apply token replacements as a single change.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param array<int, string> $renames
   *   New token contents keyed by position.
   *
   * @codeCoverageIgnore
   */
  protected function applyRenames(File $phpcs_file, array $renames): void {
    $phpcs_file->fixer->beginChangeset();

    foreach ($renames as $ptr => $content) {
      $phpcs_file->fixer->replaceToken($ptr, $content);
    }

    $phpcs_file->fixer->endChangeset();
  }

  /**
   * Find preceding comment tokens for a variable.
   *
   * Searches backwards from the variable token, skipping whitespace, and
   * collects all comment tokens until a non-whitespace/non-comment token
   * is encountered.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the variable token.
   *
   * @return array<int>
   *   Array of comment token positions, or empty array if none found.
   */
  protected function findPrecedingComment(File $phpcs_file, int $stack_ptr): array {
    $tokens = $phpcs_file->getTokens();
    $comment_tokens = [];

    $comment_types = [
      T_COMMENT,
      T_DOC_COMMENT_OPEN_TAG,
      T_DOC_COMMENT_CLOSE_TAG,
      T_DOC_COMMENT_STAR,
      T_DOC_COMMENT_WHITESPACE,
      T_DOC_COMMENT_TAG,
      T_DOC_COMMENT_STRING,
    ];

    for ($i = $stack_ptr - 1; $i >= 0; $i--) {
      $code = $tokens[$i]['code'];

      if ($code === T_WHITESPACE) {
        continue;
      }

      // Skip trailing comments on previous statements (e.g.,
      // `$other = 1; // comment`). A T_COMMENT whose preceding
      // non-whitespace token is on the same line is trailing, not preceding.
      if ($code === T_COMMENT) {
        $prev_non_ws = $phpcs_file->findPrevious(T_WHITESPACE, $i - 1, NULL, TRUE);
        if ($prev_non_ws !== FALSE && $tokens[$prev_non_ws]['line'] === $tokens[$i]['line']) {
          break;
        }
      }

      if (in_array($code, $comment_types, TRUE)) {
        $comment_tokens[] = $i;
        continue;
      }

      // Hit a non-whitespace, non-comment token — stop.
      break;
    }

    return $comment_tokens;
  }

  /**
   * Fix variable references in preceding comment tokens.
   *
   * Replaces occurrences of the old variable name with the new one in
   * comment tokens, respecting the configured comment types. Skips comments
   * that contain references to multiple distinct variables.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param array<int> $comment_tokens
   *   Array of comment token positions.
   * @param string $old_name
   *   The old variable name (without $).
   * @param string $new_name
   *   The new variable name (without $).
   * @param string $fix_comment_types
   *   Comma-separated comment types to fix: 'doc' and 'inline'.
   *
   * @codeCoverageIgnore
   */
  protected function fixCommentVariable(File $phpcs_file, array $comment_tokens, string $old_name, string $new_name, string $fix_comment_types): void {
    if ($comment_tokens === []) {
      return;
    }

    $tokens = $phpcs_file->getTokens();
    $fix_types = array_map(trim(...), explode(',', $fix_comment_types));

    // Collect text only from eligible comment token types to check for
    // multiple variables. This prevents unrelated neighboring comments
    // from blocking a valid fix.
    $all_text = '';
    foreach ($comment_tokens as $ptr) {
      $code = $tokens[$ptr]['code'];
      $is_doc = ($code === T_DOC_COMMENT_STRING);
      $is_inline = ($code === T_COMMENT);
      if (($is_doc && in_array('doc', $fix_types, TRUE)) || ($is_inline && in_array('inline', $fix_types, TRUE))) {
        $all_text .= $tokens[$ptr]['content'];
      }
    }

    // Count distinct $variable references in the eligible comment text.
    preg_match_all('/\$[a-zA-Z_]\w*/', $all_text, $matches);
    $unique_vars = array_unique($matches[0]);
    if (count($unique_vars) > 1) {
      // Multiple variables in comment — skip (requires manual fix).
      return;
    }

    $pattern = '/\$' . preg_quote($old_name, '/') . '(?![a-zA-Z0-9_])/';

    foreach ($comment_tokens as $ptr) {
      $token = $tokens[$ptr];
      $code = $token['code'];
      $content = $token['content'];

      // Check if this token type matches the configured fix types.
      $is_doc = ($code === T_DOC_COMMENT_STRING);
      $is_inline = ($code === T_COMMENT);

      if ($is_doc && !in_array('doc', $fix_types, TRUE)) {
        continue;
      }

      if ($is_inline && !in_array('inline', $fix_types, TRUE)) {
        continue;
      }

      // Only process tokens that can contain variable references.
      if (!$is_doc && !$is_inline) {
        continue;
      }

      if (preg_match($pattern, $content) === 1) {
        $new_content = (string) preg_replace($pattern, '$' . $new_name, $content);
        $phpcs_file->fixer->replaceToken($ptr, $new_content);
      }
    }
  }

}
