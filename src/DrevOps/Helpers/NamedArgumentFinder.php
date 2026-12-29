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
   * The file, fixer loop and token count that the properties below describe.
   *
   * @var array{\PHP_CodeSniffer\Files\File, int, int}|null
   */
  protected ?array $source = NULL;

  /**
   * Opening parentheses of calls, keyed by argument name and its position.
   *
   * @var array<string, array<int, int>>
   */
  protected array $calls = [];

  /**
   * Opening parentheses of the calls that can unpack an array.
   *
   * @var list<int>
   */
  protected array $unpackingCalls = [];

  /**
   * Positions of the string tokens keyed by content without the quotes.
   *
   * @var array<string, int>
   */
  protected array $strings = [];

  /**
   * Positions of the tokens that hold a string with interpolated code.
   *
   * @var list<int>
   */
  protected array $interpolatedStrings = [];

  /**
   * Positions of the T_ATTRIBUTE tokens.
   *
   * @var list<int>
   */
  protected array $attributes = [];

  /**
   * Positions of the closure and arrow function tokens.
   *
   * @var list<int>
   */
  protected array $closures = [];

  /**
   * Positions of the method names that trait uses adapt, keyed in lowercase.
   *
   * @var array<string, int>
   */
  protected array $aliases = [];

  /**
   * Function tokens of methods, keyed by lowercase name and class-like.
   *
   * @var array<string, array<int, int>>
   */
  protected array $methods = [];

  /**
   * Whether PHP always declares a function, keyed by full name and position.
   *
   * @var array<string, array<int, bool>>
   */
  protected array $functions = [];

  /**
   * Resolved names keyed by the position where they are used.
   *
   * @var array<int, non-empty-list<string>>
   */
  protected array $resolvedNames = [];

  /**
   * Class-likes that a method call can reach, keyed by class-like and method.
   *
   * @var array<string, list<int>>
   */
  protected array $reachedClasses = [];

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

    $this->load($phpcs_file);

    // A variadic parameter can collect an argument that has the new name.
    $renamed_openers = $this->calls[$new_name] ?? [];
    $openers = ($this->calls[$old_name] ?? []) + ($is_variadic ? $renamed_openers : []);
    $is_passed_elsewhere = isset($this->strings[$old_name]) || ($is_variadic && isset($this->strings[$new_name]));

    foreach ($this->interpolatedStrings as $ptr) {
      if ($this->hasInterpolatedArgument($phpcs_file, $ptr, $old_name)) {
        return NULL;
      }
    }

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
   * Indexes the tokens of a file.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   */
  protected function load(File $phpcs_file): void {
    // The fixer re-tokenizes the same File object on every pass.
    $source = [$phpcs_file, $phpcs_file->fixer->loops, $phpcs_file->numTokens];

    if ($this->source === $source) {
      return;
    }

    $this->source = $source;
    $this->calls = [];
    $this->unpackingCalls = [];
    $this->strings = [];
    $this->interpolatedStrings = [];
    $this->attributes = [];
    $this->closures = [];
    $this->aliases = [];
    $this->methods = [];
    $this->functions = [];
    $this->resolvedNames = [];
    $this->reachedClasses = [];
    $this->classes = $this->parser->parse($phpcs_file);

    foreach ($phpcs_file->getTokens() as $ptr => $token) {
      match ($token['code']) {
        T_PARAM_NAME => $this->calls[$token['content']][$ptr] = (int) array_key_last($token['nested_parenthesis']),
        T_CONSTANT_ENCAPSED_STRING => $this->strings[trim($token['content'], '\'"')] = $ptr,
        T_DOUBLE_QUOTED_STRING, T_HEREDOC => $this->interpolatedStrings[] = $ptr,
        T_ATTRIBUTE => $this->attributes[] = $ptr,
        T_CLOSURE, T_FN => $this->closures[] = $ptr,
        T_AS => $this->loadAlias($phpcs_file, $ptr),
        T_FUNCTION => $this->loadFunction($phpcs_file, $ptr),
        default => NULL,
      };

      $opener = $token['code'] === T_ELLIPSIS ? $this->findUnpackingCall($phpcs_file, $ptr) : $this->findArrayForwarderCall($phpcs_file, $ptr);

      if ($opener !== NULL) {
        $this->unpackingCalls[] = $opener;
      }
    }
  }

  /**
   * Indexes the method name that a trait use adapts.
   *
   * The name is the alias, or the name of the method when the trait use
   * changes only its visibility.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of any T_AS token.
   */
  protected function loadAlias(File $phpcs_file, int $ptr): void {
    $alias_ptr = $phpcs_file->findNext([...self::EMPTY_TOKENS, T_PUBLIC, T_PROTECTED, T_PRIVATE, T_FINAL], $ptr + 1, NULL, TRUE);

    if ($alias_ptr !== FALSE && $phpcs_file->getTokens()[$alias_ptr]['code'] === T_SEMICOLON) {
      $alias_ptr = $phpcs_file->findPrevious(self::EMPTY_TOKENS, $ptr - 1, NULL, TRUE);
    }

    if ($alias_ptr !== FALSE && $this->findEnclosingClass($phpcs_file, $ptr) !== NULL) {
      $this->aliases[strtolower($phpcs_file->getTokens()[$alias_ptr]['content'])] = $alias_ptr;
    }
  }

  /**
   * Indexes the declaration of a function or a method.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the function token.
   */
  protected function loadFunction(File $phpcs_file, int $ptr): void {
    $name = (string) $phpcs_file->getDeclarationName($ptr);
    $class_ptr = array_key_last($phpcs_file->getTokens()[$ptr]['conditions']);

    if (isset($this->classes[$class_ptr])) {
      $this->methods[strtolower($name)][$class_ptr] = $ptr;

      return;
    }

    $full_name = $this->parser->resolveClassNameAt($phpcs_file, $ptr, 'namespace\\' . $name);
    $this->functions[strtolower($full_name)][$ptr] = $this->isUnconditional($phpcs_file, $ptr);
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
    foreach ($this->unpackingCalls as $opener) {
      if ($this->isReached($phpcs_file, $function_ptr, $opener) !== FALSE) {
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

    foreach ($this->attributes as $attribute_ptr) {
      $is_inside = $attribute_ptr < $ptr && ($tokens[$attribute_ptr]['attribute_closer'] ?? 0) > $ptr;

      // A name in the arguments has more parentheses around it.
      if ($is_inside && ($tokens[$attribute_ptr]['nested_parenthesis'] ?? []) === ($tokens[$ptr]['nested_parenthesis'] ?? [])) {
        return TRUE;
      }
    }

    return FALSE;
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

    // An alias can name any method of a trait, and a trait use can change the
    // visibility of a method.
    if (isset($this->aliases[strtolower($method)])) {
      return NULL;
    }

    if (strcasecmp((string) $phpcs_file->getDeclarationName($function_ptr), $method) !== 0) {
      return FALSE;
    }

    $keyword = is_string($reference) ? strtolower($reference) : '';
    $class_ptr = is_int($reference) ? $reference : $this->findReferencedClass($phpcs_file, $ptr, $reference);

    if ($class_ptr === NULL) {
      return NULL;
    }

    $key = $class_ptr . ':' . strtolower($method) . ':' . $keyword;
    $this->reachedClasses[$key] ??= $this->findReachedClasses($phpcs_file, $class_ptr, $this->methods[strtolower($method)], $keyword);
    $reached_ptrs = $this->reachedClasses[$key];

    if ($reached_ptrs !== [] && !in_array($target_ptr, $reached_ptrs, TRUE)) {
      return FALSE;
    }

    return count($reached_ptrs) === 1 ? TRUE : NULL;
  }

  /**
   * Finds the class-likes whose declaration of a method a call can reach.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $class_ptr
   *   The position of the class-like that the method is called on.
   * @param array<int, int> $methods
   *   Declarations of the method keyed by the position of the class-like.
   * @param string $keyword
   *   What the method is called on, in lowercase, such as '$this' or 'parent'.
   *
   * @return list<int>
   *   Positions of the class-likes. Empty when an ancestor is unknown or no
   *   class-like declares the method.
   */
  protected function findReachedClasses(File $phpcs_file, int $class_ptr, array $methods, string $keyword): array {
    $reached_ptrs = $this->findDeclaringClasses($phpcs_file, $class_ptr, $methods, $keyword === 'parent') ?? [];

    // A child class can override the method unless the call names a class. In
    // a trait, 'self' is the class that uses the trait. A private method wins
    // over the method of a child class only for '$this'.
    $is_trait = $phpcs_file->getTokens()[$class_ptr]['code'] === T_TRAIT;
    $is_overridable = in_array($keyword, ['$this', 'static'], TRUE) || ($is_trait && $keyword === 'self');
    $is_private = $keyword === '$this' && isset($methods[$class_ptr]) && $this->isPrivateToClass($phpcs_file, $class_ptr, $methods[$class_ptr]);

    if ($reached_ptrs === [] || !$is_overridable || $is_private) {
      return $reached_ptrs;
    }

    $child_ptrs = array_filter(array_keys($methods), fn(int $method_class_ptr): bool => $this->isDescendant($method_class_ptr, $class_ptr));

    return array_values(array_unique(array_merge($reached_ptrs, $child_ptrs)));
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
      return $this->findCallingClass($phpcs_file, $ptr);
    }

    $this->resolvedNames[$ptr] ??= [$this->parser->resolveClassNameAt($phpcs_file, $ptr, $reference)];

    return $this->findClass($phpcs_file, $this->resolvedNames[$ptr][0]);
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
   * Finds the class-like whose scope the code at a position runs in.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the token.
   *
   * @return int|null
   *   The position of the declaring token, or NULL outside of a class-like and
   *   in a closure, because Closure::bind() can change its object and scope.
   */
  protected function findCallingClass(File $phpcs_file, int $ptr): ?int {
    $tokens = $phpcs_file->getTokens();
    $class_ptr = $this->findEnclosingClass($phpcs_file, $ptr);

    foreach ($this->closures as $closure_ptr) {
      if ($closure_ptr > $class_ptr && $closure_ptr < $ptr && ($tokens[$closure_ptr]['scope_closer'] ?? 0) > $ptr) {
        return NULL;
      }
    }

    return $class_ptr;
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
   * @param array<int, list<int>|null> $results
   *   Results keyed by the position of the class-like. NULL also marks a
   *   class-like that the lookup has not finished.
   *
   * @return list<int>|null
   *   Positions of the nearest declaring class-likes, or NULL when an ancestor
   *   is unknown.
   */
  protected function findDeclaringClasses(File $phpcs_file, int $class_ptr, array $methods, bool $is_parent_call = FALSE, array &$results = []): ?array {
    if (isset($methods[$class_ptr]) && !$is_parent_call && ($results === [] || !$this->isPrivateToClass($phpcs_file, $class_ptr, $methods[$class_ptr]))) {
      return [$class_ptr];
    }

    // Several ancestors can share an ancestor of their own.
    $results[$class_ptr] = NULL;
    $declaring_ptrs = [];

    foreach ($this->classes[$class_ptr]->ancestors as $ancestor_name) {
      $ancestor_ptr = $this->findClass($phpcs_file, $ancestor_name);

      if ($ancestor_ptr === NULL) {
        return NULL;
      }

      if (!array_key_exists($ancestor_ptr, $results)) {
        $results[$ancestor_ptr] = $this->findDeclaringClasses($phpcs_file, $ancestor_ptr, $methods, FALSE, $results);
      }

      if ($results[$ancestor_ptr] === NULL) {
        return NULL;
      }

      // Only the class that uses a trait gets its private methods.
      $is_trait = $phpcs_file->getTokens()[$ancestor_ptr]['code'] === T_TRAIT;
      $inherited_ptrs = array_filter($results[$ancestor_ptr], static fn(int $ptr): bool => $is_trait || $phpcs_file->getMethodProperties($methods[$ptr])['scope'] !== 'private');
      $declaring_ptrs = array_merge($declaring_ptrs, $inherited_ptrs);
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

      if (isset($visited[$current_ptr])) {
        continue;
      }

      $visited[$current_ptr] = TRUE;

      foreach ($this->classes[$current_ptr]->ancestors as $ancestor_name) {
        $queue = array_merge($queue, $this->findClasses($ancestor_name));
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
    $caller_ptr = $this->findCallingClass($phpcs_file, $ptr);
    $is_related = $caller_ptr !== NULL && ($caller_ptr === $class_ptr || $this->isDescendant($caller_ptr, $class_ptr));

    if ($is_related && $method['scope'] === 'private') {
      $methods = $this->methods[strtolower((string) $phpcs_file->getDeclarationName($method_ptr))];
      $is_related = in_array($class_ptr, $this->findDeclaringClasses($phpcs_file, $caller_ptr, $methods) ?? [], TRUE);
    }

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
    $this->resolvedNames[$ptr] ??= $this->parser->resolveFunctionNamesAt($phpcs_file, $ptr, $name);
    $is_first = TRUE;

    foreach ($this->resolvedNames[$ptr] as $full_name) {
      $declarations = $this->functions[strtolower($full_name)] ?? [];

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
