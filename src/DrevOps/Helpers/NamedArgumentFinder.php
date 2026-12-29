<?php

declare(strict_types=1);

namespace DrevOps\Helpers;

use PHP_CodeSniffer\Files\File;

/**
 * Finds the named arguments that refer to a parameter in the same file.
 *
 * Every call that could pass the parameter by name either certainly reaches
 * the function, certainly reaches another one, or is unknown. An unknown call
 * makes the rename of the parameter unsafe.
 */
final class NamedArgumentFinder {

  /**
   * Tokens without a meaning for the code.
   */
  protected const array EMPTY_TOKENS = [T_WHITESPACE, T_COMMENT];

  /**
   * Tokens before the name of a member.
   */
  protected const array MEMBER_TOKENS = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON];

  /**
   * Tokens that form a class reference.
   */
  protected const array REFERENCE_TOKENS = [...ClassLikeParser::NAME_TOKENS, T_SELF, T_STATIC, T_PARENT];

  /**
   * Tokens that hold a string with interpolated code.
   */
  protected const array INTERPOLATED_TOKENS = [T_DOUBLE_QUOTED_STRING, T_HEREDOC];

  /**
   * Functions that pass their named arguments to a callable.
   */
  protected const array FORWARDING_FUNCTIONS = [
    'call_user_func',
    'call_user_func_array',
    'forward_static_call',
    'forward_static_call_array',
    'register_shutdown_function',
  ];

  /**
   * Closure, reflection and fiber methods that pass their named arguments.
   */
  protected const array FORWARDING_METHODS = [
    '__invoke',
    'call',
    'invoke',
    'invokeargs',
    'newinstance',
    'newinstanceargs',
    'start',
  ];

  /**
   * Forwarding functions and methods that read the arguments from an array.
   */
  protected const array ARRAY_FORWARDERS = [
    'call_user_func_array',
    'forward_static_call_array',
    'invokeargs',
    'newinstanceargs',
  ];

  /**
   * Reads class-likes, and resolves names against namespaces and imports.
   */
  protected ClassLikeParser $parser;

  /**
   * Class-likes of the file keyed by the position of the declaring token.
   *
   * @var array<int, \DrevOps\Helpers\ClassLikeDeclaration>
   */
  protected array $classes = [];

  /**
   * Constructs a NamedArgumentFinder.
   */
  public function __construct() {
    $this->parser = new ClassLikeParser();
  }

  /**
   * Finds the named arguments that pass a parameter.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function, closure or arrow function token.
   * @param string $old_name
   *   The parameter name (without $).
   * @param string $new_name
   *   The name that the parameter gets (without $).
   *
   * @return list<int>|null
   *   Positions of the argument names, or NULL when the rename could break a
   *   call.
   */
  public function find(File $phpcs_file, int $function_ptr, string $old_name, string $new_name): ?array {
    $is_variadic = FALSE;

    foreach ($phpcs_file->getMethodParameters($function_ptr) as $parameter) {
      // PHP keeps the names of the arguments that a variadic parameter
      // collects, so no argument refers to the parameter itself.
      if ($parameter['variable_length'] && $parameter['name'] === '$' . $old_name) {
        return [];
      }

      $is_variadic = $is_variadic || $parameter['variable_length'];
    }

    // A variadic parameter can collect an argument that has the new name.
    $names = $is_variadic ? [$old_name, $new_name] : [$old_name];
    $renamed_openers = $this->findCalls($phpcs_file, $new_name);
    $openers = $this->findCalls($phpcs_file, $old_name) + ($is_variadic ? $renamed_openers : []);
    $is_passed_elsewhere = FALSE;

    foreach ($phpcs_file->getTokens() as $ptr => $token) {
      if ($token['code'] === T_CONSTANT_ENCAPSED_STRING && in_array(trim($token['content'], '\'"'), $names, TRUE)) {
        $is_passed_elsewhere = TRUE;
      }
      elseif (in_array($token['code'], self::INTERPOLATED_TOKENS, TRUE) && $this->hasInterpolatedArgument($phpcs_file, $ptr, $old_name)) {
        return NULL;
      }
    }

    if ($openers === [] && !$is_passed_elsewhere) {
      return [];
    }

    $this->classes = $this->parser->parse($phpcs_file);
    $argument_ptrs = [];

    foreach ($openers as $ptr => $opener) {
      $is_reached = $this->isReached($phpcs_file, $function_ptr, $opener);

      if ($is_reached === FALSE) {
        $is_passed_elsewhere = TRUE;
        continue;
      }

      if ($is_reached === NULL || in_array($opener, $renamed_openers, TRUE)) {
        return NULL;
      }

      $argument_ptrs[] = $ptr;
    }

    // An unpacked array can hold a name that the file passes elsewhere.
    return $is_passed_elsewhere && $this->isReachedByUnpacking($phpcs_file, $function_ptr) ? NULL : $argument_ptrs;
  }

  /**
   * Finds the calls that have a named argument.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param string $name
   *   The argument name.
   *
   * @return array<int, int>
   *   Positions of the opening parentheses, keyed by the position of the
   *   argument name.
   */
  protected function findCalls(File $phpcs_file, string $name): array {
    $openers = [];

    foreach ($phpcs_file->getTokens() as $ptr => $token) {
      if ($token['code'] === T_PARAM_NAME && $token['content'] === $name) {
        $openers[$ptr] = (int) array_key_last($token['nested_parenthesis']);
      }
    }

    return $openers;
  }

  /**
   * Checks if a call in a string has a named argument.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of a string token.
   * @param string $name
   *   The argument name.
   *
   * @return bool
   *   TRUE if the string has the argument up to the end of the token.
   */
  protected function hasInterpolatedArgument(File $phpcs_file, int $ptr, string $name): bool {
    $tokens = $phpcs_file->getTokens();
    $content = $tokens[$ptr]['content'];

    if (!str_contains($content, $name)) {
      return FALSE;
    }

    // A multiline string has 1 token per line.
    for ($i = $ptr - 1; $tokens[$i]['code'] === $tokens[$ptr]['code']; $i--) {
      $content = $tokens[$i]['content'] . $content;
    }

    return preg_match('/\{\$[^{}]*[(,]\s*' . preg_quote($name, '/') . '\s*:(?!:)/', $content) === 1;
  }

  /**
   * Checks if a call that unpacks an array could reach a function.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function, closure or arrow function token.
   *
   * @return bool
   *   TRUE if a call reaches the function or is unknown.
   */
  protected function isReachedByUnpacking(File $phpcs_file, int $function_ptr): bool {
    foreach ($phpcs_file->getTokens() as $ptr => $token) {
      $opener = $token['code'] === T_ELLIPSIS ? $this->findUnpackingCall($phpcs_file, $ptr) : $this->findArrayForwarderCall($phpcs_file, $ptr);

      if ($opener !== NULL && $this->isReached($phpcs_file, $function_ptr, $opener) !== FALSE) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Finds the call whose arguments an ellipsis unpacks.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the T_ELLIPSIS token.
   *
   * @return int|null
   *   The position of the opening parenthesis, or NULL for a variadic
   *   parameter, a first-class callable and an array.
   */
  protected function findUnpackingCall(File $phpcs_file, int $ptr): ?int {
    $tokens = $phpcs_file->getTokens();
    $opener = array_key_last($tokens[$ptr]['nested_parenthesis'] ?? []);

    if ($opener === NULL) {
      return NULL;
    }

    $owner_ptr = $tokens[$opener]['parenthesis_owner'] ?? $opener;

    if (in_array($tokens[$owner_ptr]['code'], [T_FUNCTION, T_CLOSURE, T_FN], TRUE)) {
      return NULL;
    }

    $prev_ptr = $phpcs_file->findPrevious(self::EMPTY_TOKENS, $ptr - 1, NULL, TRUE);
    $is_argument = $prev_ptr === $opener || $tokens[$prev_ptr]['code'] === T_COMMA;

    return $is_argument && !$this->isFirstClassCallable($phpcs_file, $ptr) ? $opener : NULL;
  }

  /**
   * Finds the call of a function that reads arguments from an array.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of any token.
   *
   * @return int|null
   *   The position of the opening parenthesis, or NULL when the token is not
   *   the name of such a function.
   */
  protected function findArrayForwarderCall(File $phpcs_file, int $ptr): ?int {
    $tokens = $phpcs_file->getTokens();

    if (!in_array($tokens[$ptr]['code'], ClassLikeParser::NAME_TOKENS, TRUE) || !in_array(strtolower(ltrim($tokens[$ptr]['content'], '\\')), self::ARRAY_FORWARDERS, TRUE)) {
      return NULL;
    }

    $opener = $phpcs_file->findNext(self::EMPTY_TOKENS, $ptr + 1, NULL, TRUE);

    // An unfinished call has no closing parenthesis.
    return $opener !== FALSE && isset($tokens[$opener]['parenthesis_closer']) ? $opener : NULL;
  }

  /**
   * Checks if an ellipsis creates a first-class callable.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the T_ELLIPSIS token.
   *
   * @return bool
   *   TRUE for 'name(...)'.
   */
  protected function isFirstClassCallable(File $phpcs_file, int $ptr): bool {
    $next_ptr = $phpcs_file->findNext(self::EMPTY_TOKENS, $ptr + 1, NULL, TRUE);

    return $next_ptr !== FALSE && $phpcs_file->getTokens()[$next_ptr]['code'] === T_CLOSE_PARENTHESIS;
  }

  /**
   * Checks if a call reaches a function.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function, closure or arrow function token.
   * @param int $opener
   *   The position of the opening parenthesis of the call.
   *
   * @return bool|null
   *   TRUE if the call reaches the function, FALSE if it reaches another one,
   *   NULL if it is unknown.
   */
  protected function isReached(File $phpcs_file, int $function_ptr, int $opener): ?bool {
    $is_reached = $this->isCalled($phpcs_file, $function_ptr, $opener);

    return $is_reached === FALSE && $this->isPassed($phpcs_file, $function_ptr, $opener) ? NULL : $is_reached;
  }

  /**
   * Checks if a call names a function as the called one.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function, closure or arrow function token.
   * @param int $opener
   *   The position of the opening parenthesis of the call.
   *
   * @return bool|null
   *   TRUE if the call names the function, FALSE if it names another one, NULL
   *   if it is unknown.
   */
  protected function isCalled(File $phpcs_file, int $function_ptr, int $opener): ?bool {
    $tokens = $phpcs_file->getTokens();
    $callee_ptr = (int) $phpcs_file->findPrevious(self::EMPTY_TOKENS, $opener - 1, NULL, TRUE);
    $name_ptr = $this->findNameStart($phpcs_file, $callee_ptr);
    $prev_ptr = (int) $phpcs_file->findPrevious(self::EMPTY_TOKENS, $name_ptr - 1, NULL, TRUE);

    if ($tokens[$callee_ptr]['code'] === T_ANON_CLASS) {
      return $this->isMethodReached($phpcs_file, $function_ptr, '__construct', $callee_ptr, $callee_ptr);
    }

    $name = $phpcs_file->getTokensAsString($name_ptr, $callee_ptr - $name_ptr + 1);
    $is_name = in_array($tokens[$callee_ptr]['code'], self::REFERENCE_TOKENS, TRUE);

    if ($is_name && ($tokens[$prev_ptr]['code'] === T_NEW || $this->isAttribute($phpcs_file, $name_ptr))) {
      return $this->isMethodReached($phpcs_file, $function_ptr, '__construct', $name_ptr, $name);
    }

    if ($this->isInstantiation($phpcs_file, $callee_ptr)) {
      return $this->isMethodReached($phpcs_file, $function_ptr, '__construct', $name_ptr, NULL);
    }

    if (!$is_name) {
      return $tokens[$callee_ptr]['code'] === T_ARRAY ? FALSE : NULL;
    }

    if (!in_array($tokens[$prev_ptr]['code'], self::MEMBER_TOKENS, TRUE)) {
      return in_array(strtolower(ltrim($name, '\\')), self::FORWARDING_FUNCTIONS, TRUE) ? NULL : $this->isFunctionReached($phpcs_file, $function_ptr, $name_ptr, $name);
    }

    $reference = $this->readReference($phpcs_file, $prev_ptr);

    if ($reference === NULL && in_array(strtolower($name), self::FORWARDING_METHODS, TRUE)) {
      return NULL;
    }

    $is_reached = $this->isMethodReached($phpcs_file, $function_ptr, $name, $name_ptr, $reference);

    // PHP passes a call of an inaccessible method to __callStatic().
    if ($is_reached === TRUE && $tokens[$prev_ptr]['code'] === T_DOUBLE_COLON && !$this->isStaticallyCallable($phpcs_file, $function_ptr, $name_ptr)) {
      return NULL;
    }

    return $is_reached;
  }

  /**
   * Checks if a call gets a function as an argument.
   *
   * The called code can pass its other arguments on to the function.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function, closure or arrow function token.
   * @param int $opener
   *   The position of the opening parenthesis of the call.
   *
   * @return bool
   *   TRUE if the arguments contain a closure or its callable name. For a
   *   constructor, TRUE if they contain a class name.
   */
  protected function isPassed(File $phpcs_file, int $function_ptr, int $opener): bool {
    $tokens = $phpcs_file->getTokens();
    $closer = $tokens[$opener]['parenthesis_closer'];

    if ($tokens[$function_ptr]['code'] !== T_FUNCTION) {
      return $function_ptr > $opener && $function_ptr < $closer;
    }

    $name = (string) $phpcs_file->getDeclarationName($function_ptr);
    $class = $this->classes[array_key_last($tokens[$function_ptr]['conditions'])] ?? NULL;
    $is_constructor = $class instanceof ClassLikeDeclaration && strcasecmp($name, '__construct') === 0;
    $pattern = '/(^|\\\\|::)' . preg_quote($is_constructor && $class->name !== NULL ? $this->parser->getShortName($class->name) : $name, '/') . '$/i';

    for ($ptr = $opener + 1; $ptr < $closer; $ptr++) {
      $callable = match ($tokens[$ptr]['code']) {
        T_CONSTANT_ENCAPSED_STRING => trim($tokens[$ptr]['content'], '\'"'),
        T_ELLIPSIS => $this->readFirstClassCallable($phpcs_file, $ptr),
        default => '',
      };

      if (preg_match($pattern, $callable) === 1) {
        return TRUE;
      }

      if ($is_constructor && $tokens[$ptr]['code'] === T_DOUBLE_COLON && $phpcs_file->findNext(T_STRING, $ptr + 1, $ptr + 2, FALSE, 'class') !== FALSE) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Reads the name in a first-class callable.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the T_ELLIPSIS token.
   *
   * @return string
   *   The last token of the name, or an empty string when the ellipsis does
   *   not create a callable.
   */
  protected function readFirstClassCallable(File $phpcs_file, int $ptr): string {
    if (!$this->isFirstClassCallable($phpcs_file, $ptr)) {
      return '';
    }

    $opener = (int) $phpcs_file->findPrevious(T_OPEN_PARENTHESIS, $ptr - 1);

    return $phpcs_file->getTokens()[(int) $phpcs_file->findPrevious(self::EMPTY_TOKENS, $opener - 1, NULL, TRUE)]['content'];
  }

  /**
   * Checks if a call creates an object of a class given by an expression.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $callee_ptr
   *   The position of the last token before the arguments.
   *
   * @return bool
   *   TRUE for calls such as 'new $name()' and 'new $this->names['key']()'.
   */
  protected function isInstantiation(File $phpcs_file, int $callee_ptr): bool {
    $expression_tokens = [
      ...self::EMPTY_TOKENS,
      ...self::REFERENCE_TOKENS,
      ...self::MEMBER_TOKENS,
      T_VARIABLE,
      T_OPEN_SQUARE_BRACKET,
      T_CLOSE_SQUARE_BRACKET,
      T_CONSTANT_ENCAPSED_STRING,
      T_LNUMBER,
    ];
    $new_ptr = $phpcs_file->findPrevious($expression_tokens, $callee_ptr, NULL, TRUE);

    return $new_ptr !== FALSE && $phpcs_file->getTokens()[$new_ptr]['code'] === T_NEW;
  }

  /**
   * Checks if a name is the name of an attribute.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the name before the arguments.
   *
   * @return bool
   *   TRUE for an attribute, FALSE for a name in its arguments.
   */
  protected function isAttribute(File $phpcs_file, int $ptr): bool {
    $tokens = $phpcs_file->getTokens();
    $attribute_ptr = $phpcs_file->findPrevious(T_ATTRIBUTE, $ptr - 1);

    // An attribute group before the name can be nested in the arguments of an
    // earlier attribute.
    while ($attribute_ptr !== FALSE && ($tokens[$attribute_ptr]['attribute_closer'] ?? 0) < $ptr) {
      $attribute_ptr = $phpcs_file->findPrevious(T_ATTRIBUTE, $attribute_ptr - 1);
    }

    return $attribute_ptr !== FALSE && ($tokens[$attribute_ptr]['nested_parenthesis'] ?? []) === ($tokens[$ptr]['nested_parenthesis'] ?? []);
  }

  /**
   * Reads what a method is called on.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $operator_ptr
   *   The position of the operator before the method name.
   *
   * @return string|null
   *   '$this' or a class reference as written, or NULL for another expression.
   */
  protected function readReference(File $phpcs_file, int $operator_ptr): ?string {
    $tokens = $phpcs_file->getTokens();
    $end_ptr = (int) $phpcs_file->findPrevious(self::EMPTY_TOKENS, $operator_ptr - 1, NULL, TRUE);

    if ($tokens[$operator_ptr]['code'] !== T_DOUBLE_COLON) {
      return $tokens[$end_ptr]['content'] === '$this' ? '$this' : NULL;
    }

    if (!in_array($tokens[$end_ptr]['code'], self::REFERENCE_TOKENS, TRUE)) {
      return NULL;
    }

    $start_ptr = $this->findNameStart($phpcs_file, $end_ptr);
    $prev_ptr = (int) $phpcs_file->findPrevious(self::EMPTY_TOKENS, $start_ptr - 1, NULL, TRUE);

    return in_array($tokens[$prev_ptr]['code'], self::MEMBER_TOKENS, TRUE) ? NULL : $phpcs_file->getTokensAsString($start_ptr, $end_ptr - $start_ptr + 1);
  }

  /**
   * Checks if a method call reaches a function.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function, closure or arrow function token.
   * @param string $method
   *   The name of the called method.
   * @param int $ptr
   *   The position of the call.
   * @param string|int|null $reference
   *   What the method is called on: '$this', a class reference as written, the
   *   position of an anonymous class, or NULL for another expression.
   *
   * @return bool|null
   *   TRUE if the call reaches the function, FALSE if it reaches another one,
   *   NULL if it is unknown.
   */
  protected function isMethodReached(File $phpcs_file, int $function_ptr, string $method, int $ptr, string|int|null $reference): ?bool {
    $tokens = $phpcs_file->getTokens();
    $target_ptr = array_key_last($tokens[$function_ptr]['conditions']);

    if (!isset($this->classes[$target_ptr]) || $tokens[$function_ptr]['code'] !== T_FUNCTION) {
      return FALSE;
    }

    if ($this->isAlias($phpcs_file, $method)) {
      return NULL;
    }

    if (strcasecmp((string) $phpcs_file->getDeclarationName($function_ptr), $method) !== 0) {
      return FALSE;
    }

    $keyword = is_string($reference) ? strtolower($reference) : '';
    $class_ptr = is_int($reference) ? $reference : $this->findReferencedClass($phpcs_file, $ptr, $reference);
    $methods = $this->findMethods($phpcs_file, $method);
    $reached_ptrs = $class_ptr === NULL ? NULL : $this->findDeclaringClasses($phpcs_file, $class_ptr, $methods, $keyword === 'parent');

    if ($reached_ptrs === NULL || $reached_ptrs === []) {
      return NULL;
    }

    // A child class can override the method unless the call names a class. In
    // a trait, 'self' is the class that uses the trait. A private method wins
    // over the method of a child class only for '$this'.
    $is_trait = $tokens[$class_ptr]['code'] === T_TRAIT;
    $is_overridable = in_array($keyword, ['$this', 'static'], TRUE) || ($is_trait && $keyword === 'self');
    $is_private = $keyword === '$this' && isset($methods[$class_ptr]) && $this->isPrivateToClass($phpcs_file, $class_ptr, $methods[$class_ptr]);

    if ($is_overridable && !$is_private) {
      $child_ptrs = array_filter(array_keys($methods), fn(int $method_class_ptr): bool => $this->isDescendant($method_class_ptr, $class_ptr));
      $reached_ptrs = array_unique(array_merge($reached_ptrs, $child_ptrs));
    }

    if (!in_array($target_ptr, $reached_ptrs, TRUE)) {
      return FALSE;
    }

    return count($reached_ptrs) === 1 ? TRUE : NULL;
  }

  /**
   * Checks if a trait use gives a method a name as an alias.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param string $method
   *   The method name.
   *
   * @return bool
   *   TRUE if a class-like in the file has the alias.
   */
  protected function isAlias(File $phpcs_file, string $method): bool {
    $tokens = $phpcs_file->getTokens();

    foreach ($tokens as $ptr => $token) {
      if ($token['code'] !== T_AS || $this->findEnclosingClass($phpcs_file, $ptr) === NULL) {
        continue;
      }

      $alias_ptr = $phpcs_file->findNext([...self::EMPTY_TOKENS, T_PUBLIC, T_PROTECTED, T_PRIVATE], $ptr + 1, NULL, TRUE);

      if ($alias_ptr !== FALSE && strcasecmp($tokens[$alias_ptr]['content'], $method) === 0) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Finds the class-like that a class reference names.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the reference.
   * @param string|null $reference
   *   '$this' or the class reference as written, or NULL for another
   *   expression.
   *
   * @return int|null
   *   The position of the declaring token, or NULL when it is unknown. The
   *   enclosing class-like for 'parent'.
   */
  protected function findReferencedClass(File $phpcs_file, int $ptr, ?string $reference): ?int {
    if ($reference === NULL) {
      return NULL;
    }

    if (in_array(strtolower($reference), ['$this', 'self', 'static', 'parent'], TRUE)) {
      return $this->findEnclosingClass($phpcs_file, $ptr);
    }

    return $this->findClass($phpcs_file, $this->parser->resolveClassNameAt($phpcs_file, $ptr, $reference));
  }

  /**
   * Finds the class-like with a name.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param string $class_name
   *   The fully qualified name without a leading backslash.
   *
   * @return int|null
   *   The position of the declaring token, or NULL when the file does not
   *   certainly declare the class-like.
   */
  protected function findClass(File $phpcs_file, string $class_name): ?int {
    $class_ptrs = $this->findClasses($class_name);

    return count($class_ptrs) === 1 && $this->isUnconditional($phpcs_file, $class_ptrs[0]) ? $class_ptrs[0] : NULL;
  }

  /**
   * Finds every class-like with a name.
   *
   * @param string $class_name
   *   The fully qualified name without a leading backslash.
   *
   * @return list<int>
   *   Positions of the declaring tokens.
   */
  protected function findClasses(string $class_name): array {
    return array_keys(array_filter($this->classes, static fn(ClassLikeDeclaration $class): bool => strcasecmp((string) $class->name, $class_name) === 0));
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
   *   The position of the declaring token, or NULL outside of a class-like.
   */
  protected function findEnclosingClass(File $phpcs_file, int $ptr): ?int {
    return array_key_last(array_intersect_key($this->classes, $phpcs_file->getTokens()[$ptr]['conditions']));
  }

  /**
   * Finds the class-likes that declare a method.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param string $method
   *   The method name.
   *
   * @return array<int, int>
   *   Positions of the function tokens keyed by the position of the class-like.
   */
  protected function findMethods(File $phpcs_file, string $method): array {
    $methods = [];

    foreach ($phpcs_file->getTokens() as $ptr => $token) {
      $class_ptr = array_key_last($token['conditions']);

      if ($token['code'] === T_FUNCTION && isset($this->classes[$class_ptr]) && strcasecmp((string) $phpcs_file->getDeclarationName($ptr), $method) === 0) {
        $methods[$class_ptr] = $ptr;
      }
    }

    return $methods;
  }

  /**
   * Finds the class-likes that can provide a method to a class-like.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $class_ptr
   *   The position of the class-like.
   * @param array<int, int> $methods
   *   Declarations of the method keyed by the position of the class-like.
   * @param bool $is_parent_call
   *   Whether to skip the declaration in the class-like itself.
   * @param list<int> $visited
   *   Positions of the class-likes that the lookup came through.
   *
   * @return list<int>|null
   *   Positions of the nearest declaring class-likes, or NULL when an ancestor
   *   is unknown.
   */
  protected function findDeclaringClasses(File $phpcs_file, int $class_ptr, array $methods, bool $is_parent_call = FALSE, array $visited = []): ?array {
    if (isset($methods[$class_ptr]) && !$is_parent_call && ($visited === [] || !$this->isPrivateToClass($phpcs_file, $class_ptr, $methods[$class_ptr]))) {
      return [$class_ptr];
    }

    $visited[] = $class_ptr;
    $declaring_ptrs = [];

    foreach ($this->classes[$class_ptr]->ancestors as $ancestor_name) {
      $ancestor_ptr = $this->findClass($phpcs_file, $ancestor_name);

      if ($ancestor_ptr === NULL || in_array($ancestor_ptr, $visited, TRUE)) {
        return NULL;
      }

      $ancestor_ptrs = $this->findDeclaringClasses($phpcs_file, $ancestor_ptr, $methods, FALSE, $visited);

      if ($ancestor_ptrs === NULL) {
        return NULL;
      }

      $declaring_ptrs = array_merge($declaring_ptrs, $ancestor_ptrs);
    }

    return array_values(array_unique($declaring_ptrs));
  }

  /**
   * Checks if child classes do not get a method.
   *
   * A class gets the private methods of the traits it uses.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $class_ptr
   *   The position of the class-like that declares the method.
   * @param int $method_ptr
   *   The position of the function token.
   *
   * @return bool
   *   TRUE for a private method outside of a trait.
   */
  protected function isPrivateToClass(File $phpcs_file, int $class_ptr, int $method_ptr): bool {
    return $phpcs_file->getTokens()[$class_ptr]['code'] !== T_TRAIT && $phpcs_file->getMethodProperties($method_ptr)['scope'] === 'private';
  }

  /**
   * Checks if a class-like extends, implements or uses another one.
   *
   * @param int $class_ptr
   *   The position of the class-like.
   * @param int $ancestor_ptr
   *   The position of the other class-like.
   *
   * @return bool
   *   TRUE for a direct or an indirect descendant.
   */
  protected function isDescendant(int $class_ptr, int $ancestor_ptr): bool {
    $visited = [];
    $queue = [$class_ptr];

    while ($queue !== []) {
      $current_ptr = array_shift($queue);
      $visited[] = $current_ptr;

      foreach ($this->classes[$current_ptr]->ancestors as $ancestor_name) {
        $queue = array_merge($queue, array_diff($this->findClasses($ancestor_name), $visited));
      }

      if (in_array($ancestor_ptr, $queue, TRUE)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Checks if a position in the code can call a method with '::'.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $method_ptr
   *   The position of the function token of the method.
   * @param int $ptr
   *   The position of the call.
   *
   * @return bool
   *   TRUE if the method is visible, and is static or gets an object.
   */
  protected function isStaticallyCallable(File $phpcs_file, int $method_ptr, int $ptr): bool {
    $tokens = $phpcs_file->getTokens();
    $method = $phpcs_file->getMethodProperties($method_ptr);
    $class_ptr = (int) array_key_last($tokens[$method_ptr]['conditions']);
    $caller_ptr = $this->findEnclosingClass($phpcs_file, $ptr);
    $is_related = $caller_ptr !== NULL && ($caller_ptr === $class_ptr || $this->isDescendant($caller_ptr, $class_ptr));

    if ($method['is_static']) {
      return $is_related || $method['scope'] === 'public';
    }

    foreach ($tokens[$ptr]['conditions'] as $condition_ptr => $condition_code) {
      if ($is_related && $condition_ptr > $caller_ptr && $condition_code === T_FUNCTION) {
        return !$phpcs_file->getMethodProperties($condition_ptr)['is_static'];
      }
    }

    return FALSE;
  }

  /**
   * Checks if a call by name reaches a function.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function, closure or arrow function token.
   * @param int $ptr
   *   The position of the called name.
   * @param string $name
   *   The called name as written.
   *
   * @return bool|null
   *   TRUE if the call reaches the function, FALSE if it reaches another one,
   *   NULL if it is unknown.
   */
  protected function isFunctionReached(File $phpcs_file, int $function_ptr, int $ptr, string $name): ?bool {
    $is_first = TRUE;

    foreach ($this->parser->resolveFunctionNamesAt($phpcs_file, $ptr, $name) as $full_name) {
      $declarations = $this->findFunctions($phpcs_file, $full_name);

      // A file outside of the check can declare a name that comes earlier in
      // the lookup, or the function that a condition skips.
      if (isset($declarations[$function_ptr])) {
        return $is_first && $declarations === [$function_ptr => TRUE] ? TRUE : NULL;
      }

      if (in_array(TRUE, $declarations, TRUE)) {
        return FALSE;
      }

      $is_first = FALSE;
    }

    return FALSE;
  }

  /**
   * Finds the declarations of a function that is not a method.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param string $full_name
   *   The fully qualified name without a leading backslash.
   *
   * @return array<int, bool>
   *   Whether PHP always declares the function, keyed by the position of the
   *   function token.
   */
  protected function findFunctions(File $phpcs_file, string $full_name): array {
    $declarations = [];

    foreach ($phpcs_file->getTokens() as $ptr => $token) {
      if ($token['code'] !== T_FUNCTION || in_array(end($token['conditions']), ClassLikeParser::CLASS_LIKE_TOKENS, TRUE)) {
        continue;
      }

      $declared_name = $this->parser->resolveClassNameAt($phpcs_file, $ptr, 'namespace\\' . $phpcs_file->getDeclarationName($ptr));

      if (strcasecmp($declared_name, $full_name) === 0) {
        $declarations[$ptr] = $this->isUnconditional($phpcs_file, $ptr);
      }
    }

    return $declarations;
  }

  /**
   * Checks if PHP always declares a function or a class-like of the file.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the declaring token.
   *
   * @return bool
   *   TRUE for a declaration at the top level of the file or a namespace.
   */
  protected function isUnconditional(File $phpcs_file, int $ptr): bool {
    return array_diff($phpcs_file->getTokens()[$ptr]['conditions'], [T_NAMESPACE]) === [];
  }

  /**
   * Finds the first token of a name.
   *
   * PHP_CodeSniffer 3 splits a qualified name into several tokens.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $end_ptr
   *   The position of the last token of the name.
   *
   * @return int
   *   The position of the first token.
   */
  protected function findNameStart(File $phpcs_file, int $end_ptr): int {
    return (int) $phpcs_file->findPrevious(self::REFERENCE_TOKENS, $end_ptr - 1, NULL, TRUE) + 1;
  }

}
