<?php

declare(strict_types=1);

namespace DrevOps\Helpers;

use PHP_CodeSniffer\Files\File;

/**
 * Finds the named arguments that refer to a parameter in the same file.
 *
 * Every call is resolved 1 time to the functions of the file that it can
 * reach. A call that can reach the function without certainty makes the rename
 * of the parameter unsafe.
 */
final class NamedArgumentFinder {

  /**
   * Tokens before the name of a member.
   */
  protected const array MEMBER_TOKENS = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON];

  /**
   * Tokens that form a class reference.
   */
  protected const array REFERENCE_TOKENS = [...ClassLikeParser::NAME_TOKENS, T_SELF, T_STATIC, T_PARENT];

  /**
   * Tokens before the opening parenthesis of a call.
   */
  protected const array CALLEE_TOKENS = [
    ...self::REFERENCE_TOKENS,
    T_VARIABLE,
    T_CONSTANT_ENCAPSED_STRING,
    T_DOUBLE_QUOTED_STRING,
    T_CLOSE_PARENTHESIS,
    T_CLOSE_SHORT_ARRAY,
    T_CLOSE_SQUARE_BRACKET,
    T_CLOSE_CURLY_BRACKET,
    T_ANON_CLASS,
  ];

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
   * Opening parentheses of the calls that unpack an array.
   *
   * A call that unpacks only lists is left out.
   *
   * @var array<int, int>
   */
  protected array $unpackingCalls = [];

  /**
   * Whether the brackets and the strings of the file are complete.
   */
  protected bool $isReadable = TRUE;

  /**
   * Whether the file can pass a name in a call that is not in the tokens.
   */
  protected bool $hasHiddenCalls = FALSE;

  /**
   * Words that an array key can come from, as array keys.
   *
   * @var array<string, true>
   */
  protected array $words = [];

  /**
   * The words in lowercase, because PHP ignores the case of function names.
   *
   * @var array<string, bool>
   */
  protected array $lowercaseWords = [];

  /**
   * Interpolated expressions of the strings that have parentheses.
   *
   * @var list<string>
   */
  protected array $interpolatedExpressions = [];

  /**
   * Positions of the tokens in attributes, without their arguments, as keys.
   *
   * @var array<int, true>
   */
  protected array $attributes = [];

  /**
   * Positions of the T_FN tokens.
   *
   * @var list<int>
   */
  protected array $arrowFunctions = [];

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
   * Positions of the tokens that can change the namespace or the imports.
   *
   * @var list<int>
   */
  protected array $contexts = [];

  /**
   * Full names keyed by kind, position of the context and name as written.
   *
   * @var array<string, non-empty-list<string>>
   */
  protected array $resolvedNames = [];

  /**
   * Class-likes of the file keyed by the position of the declaring token.
   *
   * @var array<int, \DrevOps\Helpers\ClassLikeDeclaration>
   */
  protected array $classes = [];

  /**
   * Positions of the class-likes keyed by lowercase full name.
   *
   * @var array<string, list<int>>
   */
  protected array $classNames = [];

  /**
   * Full names of the parent classes keyed by the position of the child class.
   *
   * @var array<int, string>
   */
  protected array $parents = [];

  /**
   * Class-likes that a class-like names as ancestors, keyed by its position.
   *
   * @var array<int, list<int>>
   */
  protected array $ancestors = [];

  /**
   * Class-likes that name a class-like as an ancestor, keyed by its position.
   *
   * @var array<int, list<int>>
   */
  protected array $children = [];

  /**
   * Functions that a call can reach, keyed by its opening parenthesis.
   *
   * @var array<int, array<int, bool>|null>
   */
  protected array $reachedFunctions = [];

  /**
   * Methods that a call on a class-like can reach, keyed by call.
   *
   * @var array<string, array<int, bool>>
   */
  protected array $reachedMethods = [];

  /**
   * Methods that a class-like has, keyed by method name and class-like.
   *
   * @var array<string, array<int, array<int, bool>|null>>
   */
  protected array $providedMethods = [];

  /**
   * Methods of the classes that extend an unknown class, keyed by name.
   *
   * @var array<string, array<int, bool>>
   */
  protected array $detachedMethods = [];

  /**
   * Callables in the arguments of a call, keyed by opening parenthesis.
   *
   * The value of a name is FALSE when only nested calls get the callable.
   *
   * @var array<int, array<string, bool>>
   */
  protected array $passedNames = [];

  /**
   * Opening parenthesis of the innermost call around a closure, keyed by it.
   *
   * @var array<int, int>
   */
  protected array $innermostCalls = [];

  /**
   * Class-likes whose constructor a call can run, keyed by its parenthesis.
   *
   * @var array<int, array<int, int>|false>
   */
  protected array $instantiatedClasses = [];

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

    if (!$this->isReadable) {
      return NULL;
    }

    // A variadic parameter can collect an argument that has the new name.
    $names = $is_variadic ? [$old_name, $new_name] : [$old_name];

    if ($this->isCalledInString($phpcs_file, $function_ptr, $names)) {
      return NULL;
    }

    $argument_ptrs = [];
    $is_passed_elsewhere = array_intersect_key($this->words, array_flip($names)) !== [];

    foreach ($this->calls[$old_name] ?? [] as $ptr => $opener) {
      $is_reached = $this->isReached($phpcs_file, $function_ptr, $opener);

      if ($is_reached === NULL) {
        return NULL;
      }

      if ($is_reached) {
        $argument_ptrs[] = $ptr;
      }
      else {
        $is_passed_elsewhere = TRUE;
      }
    }

    foreach ($this->calls[$new_name] ?? [] as $opener) {
      $is_reached = $this->isReached($phpcs_file, $function_ptr, $opener);

      if ($is_reached || ($is_reached === NULL && $is_variadic)) {
        return NULL;
      }

      $is_passed_elsewhere = $is_passed_elsewhere || $is_variadic;
    }

    if ($is_passed_elsewhere && $this->hasHiddenCalls) {
      return NULL;
    }

    foreach ($this->unpackingCalls as $opener) {
      if ($this->isReached($phpcs_file, $function_ptr, $opener) === FALSE) {
        continue;
      }

      // A call of an unknown function matters only when the file has a name
      // that the array can hold.
      if ($is_passed_elsewhere || !$this->isUnknown($phpcs_file, $function_ptr, $opener)) {
        return NULL;
      }
    }

    return $argument_ptrs;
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
    $this->isReadable = $this->hasCompleteTokens($phpcs_file);

    if (!$this->isReadable) {
      return;
    }

    $unpacking_openers = [];
    $this->innermostCalls = [];
    $this->instantiatedClasses = [];
    $this->calls = [];
    $this->unpackingCalls = [];
    $this->hasHiddenCalls = FALSE;
    $this->words = [];
    $this->interpolatedExpressions = [];
    $this->attributes = [];
    $this->arrowFunctions = [];
    $this->aliases = [];
    $this->methods = [];
    $this->functions = [];
    $this->reachedFunctions = [];
    $this->reachedMethods = [];
    $this->providedMethods = [];
    $this->detachedMethods = [];
    $this->passedNames = [];
    $this->resolvedNames = [];
    $this->contexts = $this->findContexts($phpcs_file);
    $this->loadClasses($phpcs_file);

    foreach ($phpcs_file->getTokens() as $ptr => $token) {
      match ($token['code']) {
        T_PARAM_NAME => $this->calls[$token['content']][$ptr] = (int) array_key_last($token['nested_parenthesis']),
        T_CONSTANT_ENCAPSED_STRING, T_DOUBLE_QUOTED_STRING, T_HEREDOC, T_NOWDOC => $this->loadString($phpcs_file, $ptr),
        T_VARIABLE => $this->loadProperty($phpcs_file, $ptr),
        T_ATTRIBUTE => $this->loadAttribute($phpcs_file, $ptr),
        T_FN => $this->arrowFunctions[] = $ptr,
        T_AS => $this->loadAlias($phpcs_file, $ptr),
        T_FUNCTION => $this->loadFunction($phpcs_file, $ptr),
        T_ELLIPSIS => $unpacking_openers[] = array_key_last($token['nested_parenthesis'] ?? []),
        T_EVAL => $this->hasHiddenCalls = TRUE,
        default => in_array($token['code'], ClassLikeParser::NAME_TOKENS, TRUE) ? $this->loadName($phpcs_file, $ptr) : NULL,
      };
    }

    foreach (array_unique(array_filter($unpacking_openers)) as $opener) {
      $this->loadUnpackingCall($phpcs_file, $opener);
    }

    $this->lowercaseWords = array_change_key_case($this->words);

    if (isset($this->lowercaseWords['get_defined_vars'])) {
      $variables = array_filter($phpcs_file->getTokens(), static fn(array $token): bool => $token['code'] === T_VARIABLE);

      foreach ($variables as $variable) {
        $this->words[ltrim($variable['content'], '$')] = TRUE;
      }
    }
  }

  /**
   * Checks if every bracket and string of a file has an end.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   *
   * @return bool
   *   FALSE for unfinished code, where the arguments of a call are unclear.
   */
  protected function hasCompleteTokens(File $phpcs_file): bool {
    $tokens = $phpcs_file->getTokens();

    // A string without an end takes the rest of the file.
    if (in_array($tokens[array_key_last($tokens)]['code'], [T_DOUBLE_QUOTED_STRING, T_ENCAPSED_AND_WHITESPACE], TRUE)) {
      return FALSE;
    }

    $depth = 0;

    foreach ($tokens as $token) {
      // The braces after a 'case' have no 'bracket_closer'.
      $depth += match ($token['code']) {
        T_OPEN_CURLY_BRACKET => 1,
        T_CLOSE_CURLY_BRACKET => -1,
        default => 0,
      };
      $key = match ($token['code']) {
        T_OPEN_PARENTHESIS, T_CLOSE_PARENTHESIS => 'parenthesis_closer',
        T_OPEN_SQUARE_BRACKET, T_CLOSE_SQUARE_BRACKET => 'bracket_closer',
        T_OPEN_SHORT_ARRAY, T_CLOSE_SHORT_ARRAY => 'bracket_closer',
        T_ATTRIBUTE => 'attribute_closer',
        T_PARAM_NAME => 'nested_parenthesis',
        default => 'code',
      };

      if ($depth < 0 || !isset($token[$key])) {
        return FALSE;
      }
    }

    return $depth === 0;
  }

  /**
   * Finds the namespaces and the imports.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   *
   * @return list<int>
   *   Positions of the T_NAMESPACE and T_USE tokens.
   */
  protected function findContexts(File $phpcs_file): array {
    $contexts = [];

    foreach ($phpcs_file->getTokens() as $ptr => $token) {
      if ($token['code'] !== T_NAMESPACE && ($token['code'] !== T_USE || !$this->isUnconditional($phpcs_file, $ptr))) {
        continue;
      }

      $next_ptr = (int) $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $ptr + 1, NULL, TRUE);
      $next_code = $phpcs_file->getTokens()[$next_ptr]['code'];

      // A closure has parentheses after 'use', and a relative name has a
      // separator after 'namespace'.
      if ($next_code !== T_OPEN_PARENTHESIS && $next_code !== T_NS_SEPARATOR) {
        $contexts[] = $ptr;
      }
    }

    return $contexts;
  }

  /**
   * Indexes the class-likes and the relations between them.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   */
  protected function loadClasses(File $phpcs_file): void {
    $this->classes = $this->parser->parse($phpcs_file);
    $this->classNames = [];
    $this->parents = [];
    $this->ancestors = [];
    $this->children = [];

    foreach ($this->classes as $class_ptr => $class) {
      if ($class->name !== NULL) {
        $this->classNames[strtolower($class->name)][] = $class_ptr;
      }
    }

    foreach ($this->classes as $class_ptr => $class) {
      $is_class = in_array($phpcs_file->getTokens()[$class_ptr]['code'], [T_CLASS, T_ANON_CLASS], TRUE);

      // The parser lists the extended class first.
      if ($is_class && $this->parser->readExtendedNames($phpcs_file, $class_ptr) !== []) {
        $this->parents[$class_ptr] = $class->ancestors[0];
      }

      foreach ($class->ancestors as $ancestor_name) {
        foreach ($this->findClasses($ancestor_name) as $ancestor_ptr) {
          $this->ancestors[$class_ptr][] = $ancestor_ptr;
          $this->children[$ancestor_ptr][] = $class_ptr;
        }
      }
    }
  }

  /**
   * Indexes the words of a string, and its expressions that can hold a call.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of a string token.
   */
  protected function loadString(File $phpcs_file, int $ptr): void {
    $tokens = $phpcs_file->getTokens();
    $code = $tokens[$ptr]['code'];
    $content = $tokens[$ptr]['content'];

    // The letter of an escape sequence can be next to a word.
    preg_match_all('/[a-z_\x80-\xff][\w\x80-\xff]*/i', $content . ' ' . preg_replace('/\\\\./', ' ', $content), $matches);
    $this->words += array_fill_keys($matches[0], TRUE);

    if ($code === T_CONSTANT_ENCAPSED_STRING) {
      $this->hasHiddenCalls = $this->hasHiddenCalls || in_array(strtolower(trim($content, '\'"\\')), self::ARRAY_FORWARDERS, TRUE);
    }

    // A multiline string has 1 token per line.
    if (!in_array($code, [T_DOUBLE_QUOTED_STRING, T_HEREDOC], TRUE) || $tokens[$ptr - 1]['code'] === $code) {
      return;
    }

    for ($i = $ptr + 1; ($tokens[$i]['code'] ?? NULL) === $code; $i++) {
      $content .= $tokens[$i]['content'];
    }

    foreach ($this->readExpressions($content) as $expression) {
      if (str_contains($expression, '(')) {
        $this->interpolatedExpressions[] = $expression;
        $this->hasHiddenCalls = $this->hasHiddenCalls || str_contains($expression, '...');
      }
    }
  }

  /**
   * Reads the interpolated expressions of a string.
   *
   * @param string $content
   *   The content of the string.
   *
   * @return list<string>
   *   The expressions with their braces. An expression with an unclear end,
   *   such as one with a comment, takes the rest of the string.
   */
  protected function readExpressions(string $content): array {
    $expressions = [];
    $offset = 0;

    while (preg_match('/\{\$|\$\{/', $content, $matches, PREG_OFFSET_CAPTURE, $offset) === 1) {
      $start = $matches[0][1];
      $pattern = '/\G\$?(\{(?:[^{}\'"`#\/\\\\<]|\'[^\'{}\\\\]*+\'|"[^"{}\\\\]*+"|(?1))*+\})/';
      $expression = preg_match($pattern, $content, $matches, 0, $start) === 1 ? $matches[0] : substr($content, $start);
      $expressions[] = $expression;
      $offset = $start + strlen($expression);
    }

    return $expressions;
  }

  /**
   * Indexes the tokens of an attribute group that can name an attribute.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the T_ATTRIBUTE token.
   */
  protected function loadAttribute(File $phpcs_file, int $ptr): void {
    $tokens = $phpcs_file->getTokens();

    for ($i = $ptr + 1; $i < ($tokens[$ptr]['attribute_closer'] ?? 0); $i++) {
      // A name in the arguments has more parentheses around it.
      if (($tokens[$i]['nested_parenthesis'] ?? []) === ($tokens[$ptr]['nested_parenthesis'] ?? [])) {
        $this->attributes[$i] = TRUE;
      }
    }
  }

  /**
   * Indexes the name of a property.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of any T_VARIABLE token.
   */
  protected function loadProperty(File $phpcs_file, int $ptr): void {
    $token = $phpcs_file->getTokens()[$ptr];

    if (!isset($this->classes[(int) array_key_last($token['conditions'])])) {
      return;
    }

    $opener = array_key_last($token['nested_parenthesis'] ?? []);
    $start_ptr = $opener === NULL ? $ptr : (int) $phpcs_file->findPrevious(T_COMMA, $ptr - 1, $opener);
    $modifier_ptr = $phpcs_file->findPrevious([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY, T_FINAL], $ptr - 1, max($start_ptr, (int) $opener));

    if ($opener === NULL || $modifier_ptr !== FALSE) {
      $this->words[ltrim($token['content'], '$')] = TRUE;
    }
  }

  /**
   * Indexes a name, and the call of a function that reads an array.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of a name token.
   */
  protected function loadName(File $phpcs_file, int $ptr): void {
    $tokens = $phpcs_file->getTokens();
    $name = $this->parser->getShortName($tokens[$ptr]['content']);
    $this->words[$name] = TRUE;

    if (!in_array(strtolower($name), self::ARRAY_FORWARDERS, TRUE)) {
      return;
    }

    $opener = $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $ptr + 1, NULL, TRUE);

    // An import can give the function another name.
    if ($opener === FALSE || $tokens[$opener]['code'] !== T_OPEN_PARENTHESIS) {
      $this->hasHiddenCalls = TRUE;

      return;
    }

    $arguments = $this->splitItems($phpcs_file, $opener, $tokens[$opener]['parenthesis_closer']);

    if ($arguments === []) {
      return;
    }

    // Named arguments can come in any order.
    $is_named = $phpcs_file->findNext(T_PARAM_NAME, $opener + 1, $tokens[$opener]['parenthesis_closer']) !== FALSE;

    if ($is_named || !$this->isList($phpcs_file, ...$arguments[array_key_last($arguments)])) {
      $this->unpackingCalls[$opener] = $opener;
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
    $alias_ptr = $phpcs_file->findNext([...ClassLikeParser::EMPTY_TOKENS, T_PUBLIC, T_PROTECTED, T_PRIVATE, T_FINAL], $ptr + 1, NULL, TRUE);

    if ($alias_ptr !== FALSE && $phpcs_file->getTokens()[$alias_ptr]['code'] === T_SEMICOLON) {
      $alias_ptr = $phpcs_file->findPrevious(ClassLikeParser::EMPTY_TOKENS, $ptr - 1, NULL, TRUE);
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
    $class_ptr = (int) array_key_last($phpcs_file->getTokens()[$ptr]['conditions']);

    if (isset($this->classes[$class_ptr])) {
      $this->methods[strtolower($name)][$class_ptr] = $ptr;

      return;
    }

    $full_name = $this->resolveNames($phpcs_file, $ptr, 'namespace\\' . $name, FALSE)[0];
    $this->functions[strtolower($full_name)][$ptr] = $this->isUnconditional($phpcs_file, $ptr);
  }

  /**
   * Indexes a call that unpacks an array.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $opener
   *   The position of an opening parenthesis with an ellipsis after it. The
   *   ellipsis can also belong to a variadic parameter, a first-class
   *   callable or an array.
   */
  protected function loadUnpackingCall(File $phpcs_file, int $opener): void {
    $tokens = $phpcs_file->getTokens();

    if ($this->isOwned($phpcs_file, $opener)) {
      return;
    }

    foreach ($this->splitItems($phpcs_file, $opener, $tokens[$opener]['parenthesis_closer']) as [$start_ptr, $end_ptr]) {
      $is_unpacked = $tokens[$start_ptr]['code'] === T_ELLIPSIS && !$this->isFirstClassCallable($phpcs_file, $start_ptr);

      if ($is_unpacked && !$this->isList($phpcs_file, $start_ptr + 1, $end_ptr)) {
        $this->unpackingCalls[$opener] = $opener;

        return;
      }
    }
  }

  /**
   * Splits the items between 2 brackets at the commas.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $opener
   *   The position of the opening bracket.
   * @param int $closer
   *   The position of the closing bracket.
   *
   * @return list<array{int, int}>
   *   The first position of each item without empty tokens, and the position
   *   after the item.
   */
  protected function splitItems(File $phpcs_file, int $opener, int $closer): array {
    $items = [];
    $start_ptr = $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $opener + 1, $closer, TRUE);

    while ($start_ptr !== FALSE) {
      $end_ptr = $this->findOutsideBrackets($phpcs_file, T_COMMA, $start_ptr, $closer) ?? $closer;
      $items[] = [$start_ptr, $end_ptr];
      $start_ptr = $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $end_ptr + 1, $closer, TRUE);
    }

    return $items;
  }

  /**
   * Finds a token that is not in nested brackets.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int|string $code
   *   The code of the token.
   * @param int $start
   *   The position to start at.
   * @param int $end
   *   The position to stop at (exclusive).
   *
   * @return int|null
   *   The position of the token, or NULL when there is none.
   */
  protected function findOutsideBrackets(File $phpcs_file, int|string $code, int $start, int $end): ?int {
    $tokens = $phpcs_file->getTokens();

    for ($ptr = $start; $ptr < $end; $ptr++) {
      if ($tokens[$ptr]['code'] === $code) {
        return $ptr;
      }

      // A closing bracket names itself as the closer.
      $ptr = match ($tokens[$ptr]['code']) {
        T_OPEN_PARENTHESIS => $tokens[$ptr]['parenthesis_closer'] ?? $ptr,
        T_ATTRIBUTE => $tokens[$ptr]['attribute_closer'] ?? $ptr,
        default => $tokens[$ptr]['bracket_closer'] ?? $ptr,
      };
    }

    return NULL;
  }

  /**
   * Checks if an expression is an array without string keys.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $start
   *   The position where the expression starts.
   * @param int $end
   *   The position after the expression.
   *
   * @return bool
   *   TRUE for an array literal that shows all of its keys.
   */
  protected function isList(File $phpcs_file, int $start, int $end): bool {
    $tokens = $phpcs_file->getTokens();
    $first_ptr = (int) $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $start, $end, TRUE);
    $opener = $tokens[$first_ptr]['code'] === T_ARRAY ? $tokens[$first_ptr]['parenthesis_opener'] ?? NULL : $first_ptr;
    $is_array = $opener !== NULL && ($opener !== $first_ptr || $tokens[$first_ptr]['code'] === T_OPEN_SHORT_ARRAY);
    $closer = $is_array ? $tokens[$opener]['parenthesis_closer'] ?? $tokens[$opener]['bracket_closer'] ?? NULL : NULL;

    if ($closer === NULL || $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $closer + 1, $end, TRUE) !== FALSE) {
      return FALSE;
    }

    foreach ($this->splitItems($phpcs_file, (int) $opener, $closer) as [$item_ptr, $item_end_ptr]) {
      if ($tokens[$item_ptr]['code'] === T_ELLIPSIS && !$this->isList($phpcs_file, $item_ptr + 1, $item_end_ptr)) {
        return FALSE;
      }

      $arrow_ptr = $this->findOutsideBrackets($phpcs_file, T_DOUBLE_ARROW, $item_ptr, $item_end_ptr);
      $is_number = $tokens[$item_ptr]['code'] === T_LNUMBER && $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $item_ptr + 1, NULL, TRUE) === $arrow_ptr;

      if ($arrow_ptr !== NULL && !$is_number) {
        return FALSE;
      }
    }

    return TRUE;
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
    $next_ptr = $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $ptr + 1, NULL, TRUE);

    return $next_ptr !== FALSE && $phpcs_file->getTokens()[$next_ptr]['code'] === T_CLOSE_PARENTHESIS;
  }

  /**
   * Checks if a call in a string could pass a name to a function.
   *
   * The content of a string is not tokenized, so every call that is not
   * clearly positional counts.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function, closure or arrow function token.
   * @param list<string> $names
   *   The argument names.
   *
   * @return bool
   *   TRUE if an expression in a string has 1 of the names, or a call of the
   *   function.
   */
  protected function isCalledInString(File $phpcs_file, int $function_ptr, array $names): bool {
    if ($this->interpolatedExpressions === []) {
      return FALSE;
    }

    $patterns = array_map(static fn(string $name): string => '/(?<![\w$>\x80-\xff])' . preg_quote($name, '/') . '(?![\w\x80-\xff])/', $names);

    if ($phpcs_file->getTokens()[$function_ptr]['code'] === T_FUNCTION) {
      $name = strtolower((string) $phpcs_file->getDeclarationName($function_ptr));
      $callee = preg_quote($name, '/') . ($name === '__construct' ? '|new\b(?:(?!(?<![\w\x80-\xff])new\b)[^(])*+' : '');
      // Quotes, colons, dots, comments and nested parentheses are not clearly
      // positional, except in a string without escape sequences.
      $patterns[] = '/(?<![\w\x80-\xff])(?:' . $callee . ')\s*+(?:[\/#][^(]*+)?\((?!(?:[^()\'":.\/#]|\'[^\'\\\\]*+\'|"[^"\\\\]*+")*+\))/i';
    }

    foreach ($this->interpolatedExpressions as $expression) {
      foreach ($patterns as $pattern) {
        if (preg_match($pattern, $expression) !== 0) {
          return TRUE;
        }
      }
    }

    return FALSE;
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
    $functions = $this->findReachedFunctions($phpcs_file, $opener);

    if ($functions === NULL) {
      return NULL;
    }

    if (isset($functions[$function_ptr])) {
      return $functions[$function_ptr] ? TRUE : NULL;
    }

    return $this->isPassed($phpcs_file, $function_ptr, $opener) === NULL ? FALSE : NULL;
  }

  /**
   * Checks if only code outside of the file can link a call to a function.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function, closure or arrow function token.
   * @param int $opener
   *   The position of the opening parenthesis of a call that can reach the
   *   function.
   *
   * @return bool
   *   FALSE if the call names the function, or gets it as an argument.
   */
  protected function isUnknown(File $phpcs_file, int $function_ptr, int $opener): bool {
    if ($this->isPassed($phpcs_file, $function_ptr, $opener) === TRUE) {
      return FALSE;
    }

    if (!isset($this->findReachedFunctions($phpcs_file, $opener)[$function_ptr])) {
      return TRUE;
    }

    $this->instantiatedClasses[$opener] ??= $this->findInstantiatedClasses($phpcs_file, $opener);
    $class_ptr = (int) array_key_last($phpcs_file->getTokens()[$function_ptr]['conditions']);

    return $this->instantiatedClasses[$opener] !== FALSE && !isset($this->instantiatedClasses[$opener][$class_ptr]);
  }

  /**
   * Finds the class-likes whose constructor a call can run.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $opener
   *   The position of the opening parenthesis of the call.
   *
   * @return array<int, int>|false
   *   Positions of the class, its descendants and their ancestors in the file,
   *   as array keys. FALSE when the call names no class.
   */
  protected function findInstantiatedClasses(File $phpcs_file, int $opener): array|false {
    $tokens = $phpcs_file->getTokens();
    $callee_ptr = (int) $phpcs_file->findPrevious(ClassLikeParser::EMPTY_TOKENS, $opener - 1, NULL, TRUE);
    $name_ptr = $this->findNameStart($phpcs_file, $callee_ptr);
    $prev_ptr = (int) $phpcs_file->findPrevious(ClassLikeParser::EMPTY_TOKENS, $name_ptr - 1, NULL, TRUE);
    $name = $phpcs_file->getTokensAsString($name_ptr, $callee_ptr - $name_ptr + 1);

    if ($tokens[$prev_ptr]['code'] === T_DOUBLE_COLON && strtolower($name) === '__construct') {
      $name = (string) $this->readReference($phpcs_file, $prev_ptr);
    }
    elseif ($tokens[$prev_ptr]['code'] !== T_NEW || !in_array($tokens[$callee_ptr]['code'], self::REFERENCE_TOKENS, TRUE)) {
      return FALSE;
    }

    if ($name === '') {
      return FALSE;
    }

    if (in_array(strtolower($name), ['self', 'static', 'parent'], TRUE)) {
      $class_ptr = $this->findCallingClass($phpcs_file, $name_ptr);

      if ($class_ptr === NULL) {
        return FALSE;
      }

      $class_name = strtolower($name) === 'parent' ? $this->parents[$class_ptr] ?? NULL : NULL;
      $class_ptrs = $class_name === NULL ? [$class_ptr] : $this->findClasses($class_name);
    }
    else {
      $class_ptrs = $this->findClasses($this->resolveNames($phpcs_file, $name_ptr, $name, FALSE)[0]);
    }

    $class_ptrs = [...$class_ptrs, ...$this->findRelatives($this->children, ...$class_ptrs)];

    return array_flip([...$class_ptrs, ...$this->findRelatives($this->ancestors, ...$class_ptrs)]);
  }

  /**
   * Checks if a call gets a function in its arguments.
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
   * @return bool|null
   *   TRUE if the call gets the closure or a callable name, FALSE if only a
   *   nested call gets it and can return it, NULL if there is none. For a
   *   constructor, a class name counts as the callable name.
   */
  protected function isPassed(File $phpcs_file, int $function_ptr, int $opener): ?bool {
    $tokens = $phpcs_file->getTokens();

    if ($tokens[$function_ptr]['code'] !== T_FUNCTION) {
      $openers = $tokens[$function_ptr]['nested_parenthesis'] ?? [];

      if (!isset($openers[$opener])) {
        return NULL;
      }

      $this->innermostCalls[$function_ptr] ??= $this->findInnermostCall($phpcs_file, $function_ptr);

      return $opener >= $this->innermostCalls[$function_ptr];
    }

    $this->passedNames[$opener] ??= $this->readPassedNames($phpcs_file, $opener);

    if ($this->passedNames[$opener] === []) {
      return NULL;
    }

    $name = strtolower((string) $phpcs_file->getDeclarationName($function_ptr));
    $class = $this->classes[(int) array_key_last($tokens[$function_ptr]['conditions'])] ?? NULL;

    if ($class === NULL || $name !== '__construct') {
      return $this->passedNames[$opener][$name] ?? NULL;
    }

    $class_name = strtolower($this->parser->getShortName((string) $class->name));
    $found = array_intersect_key($this->passedNames[$opener], ['::class' => TRUE, $class_name => TRUE]);

    return $found === [] ? NULL : in_array(TRUE, $found, TRUE);
  }

  /**
   * Finds the innermost call that has a token in its arguments.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of a token in parentheses.
   *
   * @return int
   *   The position of the opening parenthesis, or 0 when there is no call.
   */
  protected function findInnermostCall(File $phpcs_file, int $ptr): int {
    $openers = $phpcs_file->getTokens()[$ptr]['nested_parenthesis'];

    return (int) array_key_last(array_filter($openers, fn(int|string $opener): bool => $this->isCall($phpcs_file, (int) $opener), ARRAY_FILTER_USE_KEY));
  }

  /**
   * Checks if an opening parenthesis starts the arguments of a call.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $opener
   *   The position of the opening parenthesis.
   *
   * @return bool
   *   FALSE for an array, a declaration and a grouped expression.
   */
  protected function isCall(File $phpcs_file, int $opener): bool {
    $tokens = $phpcs_file->getTokens();
    $prev_ptr = (int) $phpcs_file->findPrevious(ClassLikeParser::EMPTY_TOKENS, $opener - 1, NULL, TRUE);

    return !$this->isOwned($phpcs_file, $opener) && in_array($tokens[$prev_ptr]['code'], self::CALLEE_TOKENS, TRUE);
  }

  /**
   * Checks if parentheses belong to a declaration, an array or a statement.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $opener
   *   The position of the opening parenthesis.
   *
   * @return bool
   *   FALSE for the arguments of an anonymous class, which it owns too.
   */
  protected function isOwned(File $phpcs_file, int $opener): bool {
    $tokens = $phpcs_file->getTokens();
    $owner_ptr = $tokens[$opener]['parenthesis_owner'] ?? NULL;

    return $owner_ptr !== NULL && $tokens[$owner_ptr]['code'] !== T_ANON_CLASS;
  }

  /**
   * Reads the names of the callables and the classes in the arguments.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $opener
   *   The position of the opening parenthesis of the call.
   *
   * @return array<string, bool>
   *   FALSE when only nested calls get the callable, keyed by lowercase name
   *   without a namespace and a class. '::class' stands for any class name
   *   constant.
   */
  protected function readPassedNames(File $phpcs_file, int $opener): array {
    $tokens = $phpcs_file->getTokens();
    $names = [];
    $nested_closer = 0;

    for ($ptr = $opener + 1; $ptr < $tokens[$opener]['parenthesis_closer']; $ptr++) {
      // The parentheses of 'name(...)' are a part of the callable.
      if ($ptr > $nested_closer && $tokens[$ptr]['code'] === T_OPEN_PARENTHESIS && $this->isCall($phpcs_file, $ptr)) {
        $next_ptr = (int) $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $ptr + 1, NULL, TRUE);
        $is_callable = $tokens[$next_ptr]['code'] === T_ELLIPSIS && $this->isFirstClassCallable($phpcs_file, $next_ptr);
        $nested_closer = $is_callable ? $nested_closer : $tokens[$ptr]['parenthesis_closer'];
      }

      $name = match ($tokens[$ptr]['code']) {
        T_CONSTANT_ENCAPSED_STRING => trim($tokens[$ptr]['content'], '\'"'),
        T_ELLIPSIS => $this->readFirstClassCallable($phpcs_file, $ptr),
        T_DOUBLE_COLON => $this->isClassNameConstant($phpcs_file, $ptr) ? '::class' : '',
        default => '',
      };

      if ($name !== '') {
        $key = $name === '::class' ? $name : strtolower((string) preg_replace('/^.*(\\\\|::)/s', '', $name));
        $names[$key] = $ptr > $nested_closer || ($names[$key] ?? FALSE);
      }
    }

    return $names;
  }

  /**
   * Checks if a double colon belongs to a class name constant.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the T_DOUBLE_COLON token.
   *
   * @return bool
   *   TRUE for 'Name::class'.
   */
  protected function isClassNameConstant(File $phpcs_file, int $ptr): bool {
    $next_ptr = (int) $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $ptr + 1, NULL, TRUE);

    return strtolower($phpcs_file->getTokens()[$next_ptr]['content']) === 'class';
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

    return $phpcs_file->getTokens()[(int) $phpcs_file->findPrevious(ClassLikeParser::EMPTY_TOKENS, $opener - 1, NULL, TRUE)]['content'];
  }

  /**
   * Finds the functions of the file that a call can reach.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $opener
   *   The position of the opening parenthesis of the call.
   *
   * @return array<int, bool>|null
   *   Whether the call certainly reaches the function, keyed by the position
   *   of the function token. NULL when the call can reach any function.
   */
  protected function findReachedFunctions(File $phpcs_file, int $opener): ?array {
    if (!array_key_exists($opener, $this->reachedFunctions)) {
      $this->reachedFunctions[$opener] = $this->resolveCall($phpcs_file, $opener);
    }

    return $this->reachedFunctions[$opener];
  }

  /**
   * Resolves a call to the functions of the file.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $opener
   *   The position of the opening parenthesis of the call.
   *
   * @return array<int, bool>|null
   *   Whether the call certainly reaches the function, keyed by the position
   *   of the function token. NULL when the call can reach any function.
   */
  protected function resolveCall(File $phpcs_file, int $opener): ?array {
    $tokens = $phpcs_file->getTokens();
    $callee_ptr = (int) $phpcs_file->findPrevious(ClassLikeParser::EMPTY_TOKENS, $opener - 1, NULL, TRUE);
    $name_ptr = $this->findNameStart($phpcs_file, $callee_ptr);
    $prev_ptr = (int) $phpcs_file->findPrevious(ClassLikeParser::EMPTY_TOKENS, $name_ptr - 1, NULL, TRUE);

    if ($tokens[$callee_ptr]['code'] === T_ANON_CLASS) {
      return $this->findReachedMethods($phpcs_file, '__construct', $callee_ptr, '');
    }

    $name = $phpcs_file->getTokensAsString($name_ptr, $callee_ptr - $name_ptr + 1);
    $is_name = in_array($tokens[$callee_ptr]['code'], self::REFERENCE_TOKENS, TRUE);

    $is_attribute = $is_name && isset($this->attributes[$name_ptr]);

    if ($is_name && ($is_attribute || $tokens[$prev_ptr]['code'] === T_NEW)) {
      // ReflectionAttribute::getArguments() returns the names in the attribute.
      $class_ptr = $is_attribute && isset($this->lowercaseWords['getarguments']) ? NULL : $this->findReferencedClass($phpcs_file, $name_ptr, $name);

      return $this->findReachedMethods($phpcs_file, '__construct', $class_ptr, strtolower($name));
    }

    if ($this->isInstantiation($phpcs_file, $callee_ptr)) {
      return $this->findReachedMethods($phpcs_file, '__construct', NULL, '');
    }

    if (!$is_name) {
      return NULL;
    }

    if (!in_array($tokens[$prev_ptr]['code'], self::MEMBER_TOKENS, TRUE)) {
      return $this->findReachedNamedFunctions($phpcs_file, $name_ptr, $name);
    }

    $reference = $this->readReference($phpcs_file, $prev_ptr);
    $functions = $this->findReachedMethods($phpcs_file, $name, $this->findReferencedClass($phpcs_file, $name_ptr, $reference), strtolower((string) $reference));

    if (count($functions) === 1 && reset($functions)) {
      // PHP passes a call of an inaccessible method to __callStatic().
      $is_callable = $tokens[$prev_ptr]['code'] !== T_DOUBLE_COLON || $this->isStaticallyCallable($phpcs_file, key($functions), $name_ptr);

      return $is_callable ? $functions : array_fill_keys($this->methods[strtolower($name)], FALSE);
    }

    // The object can be a closure or a reflection of any function.
    return in_array(strtolower($name), self::FORWARDING_METHODS, TRUE) ? NULL : $functions;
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
      ...ClassLikeParser::EMPTY_TOKENS,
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
    $end_ptr = (int) $phpcs_file->findPrevious(ClassLikeParser::EMPTY_TOKENS, $operator_ptr - 1, NULL, TRUE);

    if ($tokens[$operator_ptr]['code'] !== T_DOUBLE_COLON) {
      return $tokens[$end_ptr]['content'] === '$this' ? '$this' : NULL;
    }

    if (!in_array($tokens[$end_ptr]['code'], self::REFERENCE_TOKENS, TRUE)) {
      return NULL;
    }

    $start_ptr = $this->findNameStart($phpcs_file, $end_ptr);
    $prev_ptr = (int) $phpcs_file->findPrevious(ClassLikeParser::EMPTY_TOKENS, $start_ptr - 1, NULL, TRUE);

    return in_array($tokens[$prev_ptr]['code'], self::MEMBER_TOKENS, TRUE) ? NULL : $phpcs_file->getTokensAsString($start_ptr, $end_ptr - $start_ptr + 1);
  }

  /**
   * Finds the methods that a call can reach.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param string $method
   *   The name of the called method.
   * @param int|null $class_ptr
   *   The position of the class-like that the method is called on, or NULL when
   *   it is unknown.
   * @param string $keyword
   *   What the method is called on, in lowercase, such as '$this' or 'parent'.
   *
   * @return array<int, bool>
   *   Whether the call certainly reaches the method, keyed by the position of
   *   the function token.
   */
  protected function findReachedMethods(File $phpcs_file, string $method, ?int $class_ptr, string $keyword): array {
    $method = strtolower($method);

    // An alias can name any method of a trait, and a trait use can change the
    // visibility of a method.
    if (isset($this->aliases[$method])) {
      return array_fill_keys(array_merge(...array_values($this->methods)), FALSE);
    }

    $key = $class_ptr . ':' . $method . ':' . $keyword;

    if (!isset($this->reachedMethods[$key])) {
      $functions = $class_ptr === NULL ? NULL : $this->findCalledMethods($phpcs_file, $method, $class_ptr, $keyword);
      // Without a known method, the call can reach every method with the name.
      $functions = $functions === NULL || $functions === [] ? array_fill_keys($this->methods[$method] ?? [], FALSE) : $functions;
      $this->reachedMethods[$key] = $functions;
    }

    return $this->reachedMethods[$key];
  }

  /**
   * Finds the methods that a call on a class-like can reach.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param string $method
   *   The lowercase name of the called method.
   * @param int $class_ptr
   *   The position of the class-like that the method is called on.
   * @param string $keyword
   *   What the method is called on, in lowercase, such as '$this' or 'parent'.
   *
   * @return array<int, bool>|null
   *   Whether the call certainly reaches the method, keyed by the position of
   *   the function token. NULL when a class-like is unknown.
   */
  protected function findCalledMethods(File $phpcs_file, string $method, int $class_ptr, string $keyword): ?array {
    if ($keyword === 'parent') {
      return isset($this->parents[$class_ptr]) ? $this->findInheritedMethods($phpcs_file, $method, $this->parents[$class_ptr]) : NULL;
    }

    $functions = $this->findProvidedMethods($phpcs_file, $method, $class_ptr);
    // In a trait, 'self' is the class that uses the trait.
    $is_trait = $phpcs_file->getTokens()[$class_ptr]['code'] === T_TRAIT;
    $is_overridable = in_array($keyword, ['$this', 'static'], TRUE) || ($is_trait && $keyword === 'self');

    if ($functions === NULL || $functions === [] || !$is_overridable) {
      return $functions;
    }

    // A descendant can name the class-like by an alias.
    if (isset($this->lowercaseWords['class_alias'])) {
      return NULL;
    }

    // A private method wins over the method of a child class for '$this'.
    $function_ptr = $this->methods[$method][$class_ptr] ?? NULL;

    if ($keyword === '$this' && !$is_trait && $function_ptr !== NULL && $this->isPrivate($phpcs_file, $function_ptr)) {
      return $functions;
    }

    foreach ($this->findRelatives($this->children, $class_ptr) as $child_ptr) {
      $child_functions = $this->findProvidedMethods($phpcs_file, $method, $child_ptr);

      if ($child_functions === NULL) {
        return NULL;
      }

      $functions += $child_functions;
    }

    // A class with an unknown parent can be a child class too.
    $detached = $this->findDetachedMethods($method);
    $functions += $detached === [] ? [] : array_diff_key($detached, $this->findAncestorMethods($method, $class_ptr));

    return count($functions) === 1 ? $functions : array_fill_keys(array_keys($functions), FALSE);
  }

  /**
   * Finds the declarations that a class-like can get a method from.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param string $method
   *   The lowercase name of the method.
   * @param int $class_ptr
   *   The position of the class-like.
   *
   * @return array<int, bool>|null
   *   Whether the class-like certainly gets the method, keyed by the position
   *   of the function token. NULL when an ancestor is unknown.
   */
  protected function findProvidedMethods(File $phpcs_file, string $method, int $class_ptr): ?array {
    if (isset($this->methods[$method][$class_ptr])) {
      return [$this->methods[$method][$class_ptr] => TRUE];
    }

    if (array_key_exists($class_ptr, $this->providedMethods[$method] ?? [])) {
      return $this->providedMethods[$method][$class_ptr];
    }

    // The result of a class-like that extends itself stays unknown.
    $this->providedMethods[$method][$class_ptr] = NULL;
    $functions = [];

    foreach ($this->classes[$class_ptr]->ancestors as $ancestor_name) {
      $ancestor_functions = $this->findInheritedMethods($phpcs_file, $method, $ancestor_name);

      if ($ancestor_functions === NULL) {
        return NULL;
      }

      $functions += $ancestor_functions;
    }

    $functions = count($functions) === 1 ? $functions : array_fill_keys(array_keys($functions), FALSE);
    $this->providedMethods[$method][$class_ptr] = $functions;

    return $functions;
  }

  /**
   * Finds the declarations that an ancestor passes on for a method.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param string $method
   *   The lowercase name of the method.
   * @param string $ancestor_name
   *   The full name of the ancestor.
   *
   * @return array<int, bool>|null
   *   Whether the ancestor certainly has the method, keyed by the position of
   *   the function token. NULL when the ancestor is unknown or the method is
   *   private to it.
   */
  protected function findInheritedMethods(File $phpcs_file, string $method, string $ancestor_name): ?array {
    $ancestor_ptr = $this->findClass($phpcs_file, $ancestor_name);
    $functions = $ancestor_ptr === NULL ? NULL : $this->findProvidedMethods($phpcs_file, $method, $ancestor_ptr);

    // Only the class that uses a trait gets its private methods.
    if ($functions === NULL || $phpcs_file->getTokens()[$ancestor_ptr]['code'] === T_TRAIT) {
      return $functions;
    }

    foreach (array_keys($functions) as $function_ptr) {
      if ($this->isPrivate($phpcs_file, $function_ptr)) {
        return NULL;
      }
    }

    return $functions;
  }

  /**
   * Finds the declarations of a method in classes with an unknown parent.
   *
   * @param string $method
   *   The lowercase name of the method.
   *
   * @return array<int, bool>
   *   FALSE for each method of such a class, its child classes and the traits
   *   that they use, keyed by the position of the function token.
   */
  protected function findDetachedMethods(string $method): array {
    if (!isset($this->detachedMethods[$method])) {
      $class_ptrs = array_keys(array_filter($this->parents, fn(string $parent): bool => $this->findClasses($parent) === []));
      $class_ptrs = array_merge($class_ptrs, $this->findRelatives($this->children, ...$class_ptrs));
      $class_ptrs = array_merge($class_ptrs, $this->findRelatives($this->ancestors, ...$class_ptrs));
      $this->detachedMethods[$method] = $this->findDeclaredMethods($method, $class_ptrs);
    }

    return $this->detachedMethods[$method];
  }

  /**
   * Finds the declarations of a method in a class-like and its ancestors.
   *
   * @param string $method
   *   The lowercase name of the method.
   * @param int $class_ptr
   *   The position of the class-like.
   *
   * @return array<int, bool>
   *   FALSE for each method, keyed by the position of the function token.
   */
  protected function findAncestorMethods(string $method, int $class_ptr): array {
    return $this->findDeclaredMethods($method, [$class_ptr, ...$this->findRelatives($this->ancestors, $class_ptr)]);
  }

  /**
   * Finds the declarations of a method in class-likes.
   *
   * @param string $method
   *   The lowercase name of the method.
   * @param array<int, int> $class_ptrs
   *   The positions of the class-likes.
   *
   * @return array<int, bool>
   *   FALSE for each method, keyed by the position of the function token.
   */
  protected function findDeclaredMethods(string $method, array $class_ptrs): array {
    return array_fill_keys(array_intersect_key($this->methods[$method] ?? [], array_flip($class_ptrs)), FALSE);
  }

  /**
   * Follows a relation between class-likes.
   *
   * @param array<int, list<int>> $relations
   *   Positions of the related class-likes keyed by the position of 1.
   * @param int ...$class_ptrs
   *   Positions of the class-likes to start from.
   *
   * @return list<int>
   *   Positions of the related class-likes, each 1 time.
   */
  protected function findRelatives(array $relations, int ...$class_ptrs): array {
    $found = [];

    while ($class_ptrs !== []) {
      foreach ($relations[array_pop($class_ptrs)] ?? [] as $relative_ptr) {
        if (!isset($found[$relative_ptr])) {
          $found[$relative_ptr] = TRUE;
          $class_ptrs[] = $relative_ptr;
        }
      }
    }

    return array_keys($found);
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

    return $this->findClass($phpcs_file, $this->resolveNames($phpcs_file, $ptr, $reference, FALSE)[0]);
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
    return $this->classNames[strtolower($class_name)] ?? [];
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
   *   The position of the declaring token. NULL outside of a class-like, in a
   *   function that a method declares, and in a closure, because
   *   Closure::bind() can change its object and scope.
   */
  protected function findCallingClass(File $phpcs_file, int $ptr): ?int {
    $tokens = $phpcs_file->getTokens();
    $class_ptr = $this->findEnclosingClass($phpcs_file, $ptr);
    $scopes = array_filter($tokens[$ptr]['conditions'], static fn(int $condition_ptr): bool => $condition_ptr > $class_ptr, ARRAY_FILTER_USE_KEY);

    if (in_array(T_CLOSURE, $scopes, TRUE) || count(array_keys($scopes, T_FUNCTION, TRUE)) > 1) {
      return NULL;
    }

    foreach ($this->arrowFunctions as $arrow_function_ptr) {
      if ($arrow_function_ptr > $class_ptr && $arrow_function_ptr < $ptr && ($tokens[$arrow_function_ptr]['scope_closer'] ?? 0) > $ptr) {
        return NULL;
      }
    }

    return $class_ptr;
  }

  /**
   * Checks if a method is private.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function token.
   *
   * @return bool
   *   TRUE for a private method.
   */
  protected function isPrivate(File $phpcs_file, int $function_ptr): bool {
    return $phpcs_file->getMethodProperties($function_ptr)['scope'] === 'private';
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
    $method = $phpcs_file->getMethodProperties($method_ptr);

    if ($method['is_static'] && $method['scope'] === 'public') {
      return TRUE;
    }

    $caller_ptr = $this->findCallingClass($phpcs_file, $ptr);

    if ($caller_ptr === NULL) {
      return FALSE;
    }

    $name = strtolower((string) $phpcs_file->getDeclarationName($method_ptr));
    $functions = $method['scope'] === 'private' ? $this->findProvidedMethods($phpcs_file, $name, $caller_ptr) : $this->findAncestorMethods($name, $caller_ptr);

    if (!isset($functions[$method_ptr])) {
      return FALSE;
    }

    $function_ptr = array_search(T_FUNCTION, array_reverse($phpcs_file->getTokens()[$ptr]['conditions'], TRUE), TRUE);

    return $method['is_static'] || ($function_ptr > $caller_ptr && !$phpcs_file->getMethodProperties((int) $function_ptr)['is_static']);
  }

  /**
   * Finds the functions that a call by name can reach.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position of the called name.
   * @param string $name
   *   The called name as written.
   *
   * @return array<int, bool>|null
   *   Whether the call certainly reaches the function, keyed by the position
   *   of the function token. NULL when the called function calls another one.
   */
  protected function findReachedNamedFunctions(File $phpcs_file, int $ptr, string $name): ?array {
    $full_names = array_map(strtolower(...), $this->resolveNames($phpcs_file, $ptr, $name, TRUE));

    if (array_intersect($full_names, self::FORWARDING_FUNCTIONS) !== []) {
      return NULL;
    }

    $functions = [];

    foreach ($full_names as $i => $full_name) {
      $declarations = $this->functions[$full_name] ?? [];
      // A file outside of the check can declare a name that comes earlier in
      // the lookup, or the function that a condition skips.
      $is_certain = $i === 0 && count($declarations) === 1 && reset($declarations);
      $functions += array_fill_keys(array_keys($declarations), $is_certain);

      if (in_array(TRUE, $declarations, TRUE)) {
        break;
      }
    }

    return $functions;
  }

  /**
   * Resolves a name against the namespace and the imports at a position.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $ptr
   *   The position where the name is used.
   * @param string $name
   *   The name as written.
   * @param bool $is_function
   *   Whether the name is the name of a function.
   *
   * @return non-empty-list<string>
   *   The full names, in the order in which PHP looks them up.
   */
  protected function resolveNames(File $phpcs_file, int $ptr, string $name, bool $is_function): array {
    $context = 0;

    foreach ($this->contexts as $context_ptr) {
      if ($context_ptr > $ptr) {
        break;
      }

      $context = $context_ptr;
    }

    $key = (int) $is_function . ':' . $context . ':' . $name;
    // The names stay the same up to the next context.
    $this->resolvedNames[$key] ??= $is_function ? $this->parser->resolveFunctionNamesAt($phpcs_file, $context + 1, $name) : [$this->parser->resolveClassNameAt($phpcs_file, $context + 1, $name)];

    return $this->resolvedNames[$key];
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
