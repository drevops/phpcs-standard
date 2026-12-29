<?php

declare(strict_types=1);

namespace DrevOps\Sniffs\NamingConventions;

use DrevOps\Helpers\NamedArgumentFinder;
use PHP_CodeSniffer\Files\File;

/**
 * Enforces consistent naming convention for function/method parameters.
 *
 * This sniff checks that parameters of functions, methods, closures and arrow
 * functions use the configured naming format (snakeCase or camelCase). Local
 * variables and class properties are excluded. A parameter is also excluded
 * when an ancestor class, interface or trait declares the same method with a
 * parameter of the same name.
 */
final class ParameterNamingSniff extends AbstractVariableNamingSniff {

  /**
   * Error code for non-snake_case parameters.
   */
  public const string CODE_PARAMETER_NOT_SNAKE_CASE = 'NotSnakeCase';

  /**
   * Error code for non-camelCase parameters.
   */
  public const string CODE_PARAMETER_NOT_CAMEL_CASE = 'NotCamelCase';

  /**
   * Finds the named arguments to rename with a parameter.
   */
  protected ?NamedArgumentFinder $namedArgumentFinder = NULL;

  /**
   * {@inheritdoc}
   */
  public function process(File $phpcsFile, $stackPtr): void {
    $tokens = $phpcsFile->getTokens();
    $var_name = ltrim($tokens[$stackPtr]['content'] ?? '', '$');

    if ($this->isReserved($var_name)) {
      return;
    }

    if ($this->hasLeadingUnderscore($var_name)) {
      return;
    }

    // Only process parameters (declaration only, not usage in body).
    // Local variables handled by LocalVariableNamingSniff.
    if (!$this->isParameter($phpcsFile, $stackPtr, FALSE)) {
      return;
    }

    // Keep names that an ancestor declares for the same method, so named
    // arguments written against the ancestor keep working.
    if ($this->isInheritedParameter($phpcsFile, $stackPtr)) {
      return;
    }

    if (!$this->isValidFormat($var_name)) {
      $suggestion = $this->toFormat($var_name);
      $error = 'Variable "$%s" is not in %s format; try "$%s"';
      $data = [$var_name, $this->format, $suggestion];

      $error_code = ($this->format === 'snakeCase') ?
        self::CODE_PARAMETER_NOT_SNAKE_CASE :
        self::CODE_PARAMETER_NOT_CAMEL_CASE;

      $renames = $this->getRenames($phpcsFile, $stackPtr, $var_name, $suggestion);
      $argument_ptrs = $renames === NULL ? NULL : $this->findNamedArguments($phpcsFile, $stackPtr, $var_name, $suggestion);

      // A partial or colliding rename changes what the checked code does.
      if ($renames === NULL || $argument_ptrs === NULL) {
        $phpcsFile->addError($error, $stackPtr, $error_code, $data);

        return;
      }

      $fix = $phpcsFile->addFixableError(
        $error,
        $stackPtr,
        $error_code,
        $data
      );

      // @codeCoverageIgnoreStart
      if ($fix === TRUE) {
        $this->applyRenames($phpcsFile, $renames + array_fill_keys($argument_ptrs, $suggestion));

        $this->fixDocblockParam($phpcsFile, $stackPtr, $var_name, $suggestion);

        foreach (array_keys($renames) as $use_ptr) {
          $this->fixCommentVariable($phpcsFile, $this->findPrecedingComment($phpcsFile, $use_ptr), $var_name, $suggestion, 'doc');
        }
      }
      // @codeCoverageIgnoreEnd
    }
  }

  /**
   * Find the named arguments that a rename of a parameter must change.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the parameter variable token.
   * @param string $old_name
   *   The old parameter name (without $).
   * @param string $new_name
   *   The new parameter name (without $).
   *
   * @return list<int>|null
   *   Positions of the argument names, or NULL when the rename could break a
   *   call.
   */
  protected function findNamedArguments(File $phpcs_file, int $stack_ptr, string $old_name, string $new_name): ?array {
    $this->namedArgumentFinder ??= new NamedArgumentFinder();
    $function_ptr = $this->findParameterListOwner($phpcs_file, $stack_ptr);

    return $function_ptr === FALSE ? [] : $this->namedArgumentFinder->find($phpcs_file, $function_ptr, $old_name, $new_name);
  }

  /**
   * Find the docblock for a function/method.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function token.
   *
   * @return int|false
   *   The position of the docblock open tag, or FALSE if not found.
   */
  protected function findFunctionDocblock(File $phpcs_file, int $function_ptr): int|false {
    $tokens = $phpcs_file->getTokens();

    $skip_tokens = [
      T_WHITESPACE,
      T_COMMENT,
      T_ATTRIBUTE,
      T_ATTRIBUTE_END,
      T_PUBLIC,
      T_PROTECTED,
      T_PRIVATE,
      T_STATIC,
      T_FINAL,
      T_ABSTRACT,
    ];

    $search = $phpcs_file->findPrevious($skip_tokens, $function_ptr - 1, NULL, TRUE);

    if ($search !== FALSE && $tokens[$search]['code'] === T_DOC_COMMENT_CLOSE_TAG) {
      return $tokens[$search]['comment_opener'] ?? FALSE;
    }

    return FALSE;
  }

  /**
   * Fix the parameter name in the docblock @param tag.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $stack_ptr
   *   The position of the parameter variable token.
   * @param string $old_name
   *   The old parameter name (without $).
   * @param string $new_name
   *   The new parameter name (without $).
   *
   * @codeCoverageIgnore
   */
  protected function fixDocblockParam(File $phpcs_file, int $stack_ptr, string $old_name, string $new_name): void {
    $tokens = $phpcs_file->getTokens();

    $function_ptr = $this->findParameterListOwner($phpcs_file, $stack_ptr);
    if ($function_ptr === FALSE) {
      return;
    }

    $docblock_start = $this->findFunctionDocblock($phpcs_file, $function_ptr);
    if ($docblock_start === FALSE) {
      return;
    }

    $docblock_end = $tokens[$docblock_start]['comment_closer'] ?? FALSE;
    if ($docblock_end === FALSE) {
      return;
    }

    for ($i = $docblock_start; $i < $docblock_end; $i++) {
      if ($tokens[$i]['code'] === T_DOC_COMMENT_TAG && $tokens[$i]['content'] === '@param') {
        // The format is typically: @param type $paramName description.
        for ($j = $i + 1; $j < $docblock_end; $j++) {
          $token = $tokens[$j];

          if ($token['code'] === T_DOC_COMMENT_STRING) {
            $content = $token['content'];

            if (preg_match('/\$' . preg_quote($old_name, '/') . '(?![a-zA-Z0-9_])/', $content) === 1) {
              $new_content = preg_replace(
                '/\$' . preg_quote($old_name, '/') . '(?![a-zA-Z0-9_])/',
                '$' . $new_name,
                $content
              );
              $phpcs_file->fixer->replaceToken($j, $new_content);
              break;
            }
          }

          if ($token['code'] === T_DOC_COMMENT_TAG) {
            break;
          }
        }
      }
    }
  }

}
