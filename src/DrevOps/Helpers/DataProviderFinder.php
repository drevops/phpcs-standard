<?php

declare(strict_types=1);

namespace DrevOps\Helpers;

use PHP_CodeSniffer\Files\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;

/**
 * Finds the data providers that a method names in its docblock and attributes.
 *
 * External providers are skipped.
 */
final class DataProviderFinder {

  /**
   * The class of the attribute that names a data provider.
   */
  protected const string ATTRIBUTE_CLASS = DataProvider::class;

  /**
   * The class of the attribute that names a data provider of another class.
   */
  protected const string EXTERNAL_ATTRIBUTE_CLASS = DataProviderExternal::class;

  /**
   * Modifiers of a method.
   */
  protected const array MODIFIER_TOKENS = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT];

  /**
   * Finds the data providers of a method.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function token.
   *
   * @return array<int, string>
   *   Provider method names in source order, keyed by the position of the
   *   token that holds the name: T_DOC_COMMENT_STRING for an annotation,
   *   T_CONSTANT_ENCAPSED_STRING for an attribute. A name repeats when the
   *   method names the provider more than once.
   */
  public function find(File $phpcs_file, int $function_ptr): array {
    return array_filter($this->readHeader($phpcs_file, $function_ptr), static fn(?string $name): bool => $name !== NULL && !str_contains($name, '::'));
  }

  /**
   * Checks if an attribute of a method names a provider in an unknown way.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function token.
   *
   * @return bool
   *   TRUE if the method name in a 'DataProvider' or 'DataProviderExternal'
   *   attribute is missing, is not a single string literal or can contain an
   *   escape sequence.
   */
  public function hasUnknownName(File $phpcs_file, int $function_ptr): bool {
    $tokens = $phpcs_file->getTokens();

    foreach ($this->readHeader($phpcs_file, $function_ptr) as $ptr => $name) {
      if ($name === NULL || ($tokens[$ptr]['code'] === T_CONSTANT_ENCAPSED_STRING && str_contains($name, '\\'))) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Reads the provider names in the docblock and the attributes of a method.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $function_ptr
   *   The position of the function token.
   *
   * @return array<int, string|null>
   *   Names in source order, including external annotations, keyed by the
   *   position of the token that holds the name. NULL, keyed by the position
   *   of the opening parenthesis, for an attribute without a readable name.
   */
  protected function readHeader(File $phpcs_file, int $function_ptr): array {
    $tokens = $phpcs_file->getTokens();
    $providers = [];
    $has_docblock = FALSE;

    for ($ptr = $function_ptr - 1; $ptr > 0; $ptr--) {
      $token = $tokens[$ptr];

      // The closer has no opener when the parentheses of the attribute are
      // unbalanced.
      if ($token['code'] === T_ATTRIBUTE_END && isset($token['attribute_opener'])) {
        $providers += $this->readAttributes($phpcs_file, $token['attribute_opener'], $ptr);
        $ptr = $token['attribute_opener'];
      }
      elseif ($token['code'] === T_DOC_COMMENT_CLOSE_TAG) {
        // PHP assigns only the last docblock before a function to it.
        $providers += $has_docblock ? [] : $this->readDocblock($phpcs_file, $token['comment_opener'], $ptr);
        $has_docblock = TRUE;
        $ptr = $token['comment_opener'];
      }
      elseif (!in_array($token['code'], [...ClassLikeParser::EMPTY_TOKENS, ...self::MODIFIER_TOKENS], TRUE)) {
        break;
      }
    }

    ksort($providers);

    return $providers;
  }

  /**
   * Reads the names in the '@dataProvider' tags of a docblock.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $opener
   *   The position of the docblock opener.
   * @param int $closer
   *   The position of the docblock closer.
   *
   * @return array<int, string>
   *   Names keyed by the position of the token that holds the name.
   */
  protected function readDocblock(File $phpcs_file, int $opener, int $closer): array {
    $tokens = $phpcs_file->getTokens();
    $names = [];

    for ($ptr = $opener + 1; $ptr < $closer; $ptr++) {
      if ($tokens[$ptr]['code'] !== T_DOC_COMMENT_TAG || $tokens[$ptr]['content'] !== '@dataProvider') {
        continue;
      }

      $name_ptr = $phpcs_file->findNext(T_DOC_COMMENT_STRING, $ptr + 1, $ptr + 3);

      if ($name_ptr !== FALSE) {
        $names[$name_ptr] = trim($tokens[$name_ptr]['content']);
      }
    }

    return $names;
  }

  /**
   * Reads the names in the 'DataProvider' attributes of an attribute group.
   *
   * A 'DataProviderExternal' attribute counts only without a readable name.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $opener
   *   The position of the attribute opener.
   * @param int $closer
   *   The position of the attribute closer.
   *
   * @return array<int, string|null>
   *   Names keyed by the position of the token that holds the name. NULL,
   *   keyed by the position of the opening parenthesis, for an attribute
   *   without a readable name.
   */
  protected function readAttributes(File $phpcs_file, int $opener, int $closer): array {
    $tokens = $phpcs_file->getTokens();
    $names = [];
    $attribute = '';

    for ($ptr = $opener + 1; $ptr < $closer; $ptr++) {
      $token = $tokens[$ptr];

      if (in_array($token['code'], ClassLikeParser::NAME_TOKENS, TRUE)) {
        $attribute .= $token['content'];
      }
      elseif ($token['code'] === T_COMMA) {
        $attribute = '';
      }
      elseif ($token['code'] === T_OPEN_PARENTHESIS) {
        $arguments_closer = $token['parenthesis_closer'] ?? $closer;

        if ($this->isAttribute($attribute, self::ATTRIBUTE_CLASS)) {
          $name_ptr = $this->findNameArgument($phpcs_file, $ptr, $arguments_closer);
          $names[$name_ptr ?? $ptr] = $name_ptr === NULL ? NULL : trim($tokens[$name_ptr]['content'], '\'"');
        }
        elseif ($this->isAttribute($attribute, self::EXTERNAL_ATTRIBUTE_CLASS)) {
          $name_ptr = $this->findExternalNameArgument($phpcs_file, $ptr, $arguments_closer);
          $names += $name_ptr === NULL || str_contains($tokens[$name_ptr]['content'], '\\') ? [$ptr => NULL] : [];
        }

        $ptr = $arguments_closer;
      }
    }

    return $names;
  }

  /**
   * Checks if an attribute is an attribute of PHPUnit.
   *
   * @param string $attribute
   *   The attribute name as written.
   * @param class-string $class_name
   *   The class of the attribute.
   *
   * @return bool
   *   TRUE for the full class name, and for a short or qualified name with the
   *   same last segment. Imports are not resolved.
   */
  protected function isAttribute(string $attribute, string $class_name): bool {
    if (str_starts_with($attribute, '\\')) {
      return strcasecmp($attribute, '\\' . $class_name) === 0;
    }

    $parser = new ClassLikeParser();

    return strcasecmp($parser->getShortName($attribute), $parser->getShortName($class_name)) === 0;
  }

  /**
   * Finds the argument with the method name of a 'DataProviderExternal'.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $opener
   *   The position of the opening parenthesis of the arguments.
   * @param int $closer
   *   The position of the closing parenthesis of the arguments.
   *
   * @return int|null
   *   The position of the string, or NULL when the argument is missing or is
   *   not a single string literal.
   */
  protected function findExternalNameArgument(File $phpcs_file, int $opener, int $closer): ?int {
    $first_ptr = $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $opener + 1, $closer, TRUE);

    if ($first_ptr !== FALSE && $phpcs_file->getTokens()[$first_ptr]['code'] === T_PARAM_NAME) {
      return $this->findNameArgument($phpcs_file, $opener, $closer);
    }

    $comma_ptr = $phpcs_file->findNext(T_COMMA, $opener + 1, $closer);

    return $comma_ptr === FALSE ? NULL : $this->findNameArgument($phpcs_file, $comma_ptr, $closer);
  }

  /**
   * Finds the argument with the method name of a 'DataProvider' attribute.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcs_file
   *   The file being scanned.
   * @param int $opener
   *   The position of the token before the argument.
   * @param int $closer
   *   The position of the closing parenthesis of the arguments.
   *
   * @return int|null
   *   The position of the string, or NULL when the argument is missing or is
   *   not a single string literal.
   */
  protected function findNameArgument(File $phpcs_file, int $opener, int $closer): ?int {
    $tokens = $phpcs_file->getTokens();
    $name_ptr = $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $opener + 1, $closer, TRUE);

    if ($name_ptr !== FALSE && $tokens[$name_ptr]['code'] === T_PARAM_NAME) {
      $label_ptr = $phpcs_file->findNext(T_PARAM_NAME, $name_ptr, $closer, FALSE, 'methodName');
      $name_ptr = $label_ptr === FALSE ? FALSE : $phpcs_file->findNext([...ClassLikeParser::EMPTY_TOKENS, T_COLON], $label_ptr + 1, $closer, TRUE);
    }

    if ($name_ptr === FALSE || $tokens[$name_ptr]['code'] !== T_CONSTANT_ENCAPSED_STRING) {
      return NULL;
    }

    $next_ptr = $phpcs_file->findNext(ClassLikeParser::EMPTY_TOKENS, $name_ptr + 1, $closer, TRUE);

    return $next_ptr === FALSE || $tokens[$next_ptr]['code'] === T_COMMA ? $name_ptr : NULL;
  }

}
