# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

This is a PHP_CodeSniffer (PHPCS) standard package (`drevops/phpcs-standard`) that enforces configurable naming (snakeCase or camelCase) for local variables and parameters, and the naming and order of PHPUnit data providers.

**Key Goals:**
- Enforce consistent naming conventions for local variables and function/method parameters
- Support configurable formats: snakeCase (default) or camelCase
- Enforce the prefix, the matching name and the position of PHPUnit data providers
- Exclude class properties from naming enforcement (properties follow different conventions)
- Preserve parameter names that an ancestor class, interface or trait declares for the same method
- Resolve ancestors in Drupal extension namespaces, which Drupal registers at runtime
- Fix variable, parameter and data provider prefix violations through `phpcbf`, and leave a violation unfixed when the rename could change behavior
- Provide a standalone, reusable PHPCS standard for the DrevOps ecosystem

## Development Commands

### Dependencies
```bash
composer install
```

### Linting
Runs PHPCS, PHPStan and Rector in dry-run mode:
```bash
composer lint
```

Fix auto-fixable issues with PHPCBF and Rector:
```bash
composer lint-fix
```

### Testing
Run tests without coverage:
```bash
composer test
```

Run tests with coverage (generates HTML and Cobertura reports in `.logs/`):
```bash
composer test-coverage
```

Coverage reports are generated in:
- HTML: `.logs/.coverage-html/index.html`
- Cobertura XML: `.logs/cobertura.xml`

Run a single test file:
```bash
./vendor/bin/phpunit tests/Unit/AbstractVariableNamingSniffTest.php
./vendor/bin/phpunit tests/Unit/LocalVariableNamingSniffTest.php
./vendor/bin/phpunit tests/Unit/ParameterNamingSniffTest.php
```

Run only unit tests or functional tests:
```bash
./vendor/bin/phpunit tests/Unit/
./vendor/bin/phpunit tests/Functional/
```

Run a specific test method:
```bash
./vendor/bin/phpunit --filter testMethodName
```

### Other Commands
Reset dependencies:
```bash
composer reset
```

Validate composer.json:
```bash
composer validate
composer normalize --dry-run
```

## Code Architecture

### Directory Structure
- `src/DrevOps/` - Source code for the PHPCS standard
  - `Helpers/` - Non-sniff classes (outside `Sniffs/`, so PHPCS doesn't register them)
    - `ClassLikeDeclaration.php` - Value object: a class-like's name, ancestors and non-private method parameter names
    - `ClassLikeParser.php` - Reads class-like declarations, namespaces and imports from a token stream
    - `DataProviderFinder.php` - Finds the data providers that a method names in its docblock and attributes
    - `DrupalNamespaceMap.php` - Maps Drupal extension namespaces to their `src` and `tests/src` directories
    - `DrupalRootResolver.php` - Resolves the Drupal root from the `drupalRoot` property or the `drupal/core` install path
    - `InheritanceResolver.php` - Finds the parameter names that ancestors declare for a method
    - `NamedArgumentFinder.php` - Finds the named arguments in the file that refer to a parameter
    - `TestClassDetector.php` - Checks if a class is a test class by its name or its parent name
  - `Sniffs/NamingConventions/`
    - `AbstractVariableNamingSniff.php` - Base class with shared functionality
    - `LocalVariableNamingSniff.php` - Enforces the configured format for local variables
    - `ParameterNamingSniff.php` - Enforces the configured format for parameters
  - `Sniffs/TestingPractices/`
    - `DataProviderPrefixSniff.php` - Enforces a prefix for data provider names
    - `DataProviderMatchesTestNameSniff.php` - Enforces that a data provider name ends with the test name
    - `DataProviderOrderSniff.php` - Enforces the position of data providers relative to their tests
  - `ruleset.xml` - DrevOps standard definition
- `tests/` - PHPUnit tests organized by type:
  - `Unit/` - Unit tests for individual sniff methods (using reflection)
    - `AbstractVariableNamingSniffTest.php` - Tests shared base class methods
    - `LocalVariableNamingSniffTest.php` - Tests local variable sniff
    - `ParameterNamingSniffTest.php` - Tests parameter sniff
    - `ClassLikeParserTest.php` - Tests declaration parsing and class name resolution
    - `DataProviderFinderTest.php` - Tests the data provider lookup
    - `DrupalNamespaceMapTest.php` - Tests extension discovery and class file lookup
    - `DrupalRootResolverTest.php` - Tests root detection and the `drupalRoot` values
    - `InheritanceResolverTest.php` - Tests ancestor lookup and inherited parameter names
    - `NamedArgumentFinderTest.php` - Tests which calls the fixer changes and which ones make a rename unsafe
    - `TestClassDetectorTest.php` - Tests the test class check
    - `DataProviderPrefixSniffTest.php` - Tests data provider prefix sniff
    - `DataProviderMatchesTestNameSniffTest.php` - Tests data provider name sniff
    - `DataProviderOrderSniffTest.php` - Tests data provider order sniff
    - `UnitTestCase.php` - Base test class with helper methods
  - `Functional/` - Integration tests that run actual `phpcs` and `phpcbf` commands, and tests of the Release Drafter and Renovate configs
  - `Fixtures/` - Test fixture files with intentional violations
- `.github/workflows/` - CI/CD pipelines
- `phpcs.xml` - Project's own PHPCS configuration (based on Drupal standard)

### Sniff Implementation

The 2 naming sniffs extend an **abstract base class**. The 3 data provider sniffs implement the PHPCS `Sniff` interface directly.

#### AbstractVariableNamingSniff

Base class (src/DrevOps/Sniffs/NamingConventions/AbstractVariableNamingSniff.php) containing shared functionality:

**Public properties:**
- `$format` - Configurable naming convention ('snakeCase' or 'camelCase', default: 'snakeCase')
- `$drupalRoot` - Drupal root for resolving ancestors in Drupal extension namespaces (unset: detected from `drupal/core`; a path: replaces the detected root, relative to the working directory; `FALSE`: off). Only ParameterNaming looks ancestors up, so LocalVariableNaming ignores it

**Core methods:**
- `register()` - Registers T_VARIABLE token for processing
- `isReserved()` - Identifies PHP reserved variables (`$this`, `$argc`, `$argv` and the superglobals)
- `hasLeadingUnderscore()` - Identifies names that both sniffs skip, such as `$_unused`
- `isSnakeCase()` - Validates snake_case format using regex
- `isCamelCase()` - Validates camelCase format using regex
- `isValidFormat()` - Validates variable name against configured format
- `toSnakeCase()` - Converts variable name to snake_case
- `toCamelCase()` - Converts variable name to camelCase
- `toFormat()` - Converts variable name to the configured format

**Helper methods:**
- `getParameterNames()` - Extracts parameter names from a function, closure or arrow function signature, or from a closure `use` clause (through `File::getMethodParameters()`; a `use` clause without parentheses yields no names instead of an exception)
- `findParameterListOwner()` - Finds the function, closure or arrow function whose parameter list contains a variable (from `nested_parenthesis`; a closure body nested in the list, as a PHP 8.5 default value or attribute argument, doesn't count)
- `findEnclosingFunction()` - Finds the innermost function, closure or arrow function whose body contains a token (innermost `conditions` entry, stopping at class-likes, then a backwards search for `T_FN`, which PHPCS never adds to `conditions`)
- `findDeclaringFunction()` - Finds the function that declares a variable as a parameter, moving outwards only through closures that import it with `use` and through arrow functions
- `capturesVariable()` - Checks if a closure (`use` clause) or an arrow function (always) takes a variable from the enclosing scope
- `isPromotedProperty()` - Detects promoted constructor properties (through `property_visibility` of `File::getMethodParameters()`)
- `isParameter()` - Checks if variable is a parameter (signature only, or with uses in bodies resolved through `findDeclaringFunction()`)
- `isProperty()` - Distinguishes class properties from local variables (a variable directly in a class-like body and outside of a parameter list, or a promoted property)
- `isStaticPropertyAccess()` - Detects a variable after `::`, such as `self::$name`
- `findVariableScope()` - Lists the functions through which a name refers to the same variable, from the innermost one to its owner (0 for the file scope)
- `getRenames()` / `findRenames()` - Collects the replacements that rename a variable in its whole scope, including `T_DOUBLE_QUOTED_STRING` and `T_HEREDOC` tokens. Returns `NULL` when the rename could change behavior (name collision, reserved name, `global`, `compact()`, `extract()`, `get_defined_vars()`, variable variables, ambiguous interpolation); the sniff then calls `addError()` instead of `addFixableError()`
- `applyRenames()` - Applies the replacements as 1 fixer changeset, so a conflict rolls back the whole rename
- `findPrecedingComment()` / `fixCommentVariable()` - Finds the comments directly before a use and renames the variable in them. Skips comments that name more than 1 variable
- `isInheritedParameter()` - Detects parameters whose name an ancestor declares for the same method (delegates to `InheritanceResolver`, created once with the root that `DrupalRootResolver` resolves from `$drupalRoot`)

#### InheritanceResolver

Resolves the ancestors of the method's class-like (extended class, implemented or extended interfaces, used traits, transitively) and returns the parameter names they declare for the method:
- Lookup order: the file being checked, classes already loaded in the PHPCS process (`ReflectionClass`, autoloading disabled), source files located by Composer's registered class loaders (`findFile()`), then, when constructed with a Drupal root, source files located by `DrupalNamespaceMap`. Located files are tokenized with the PHPCS tokenizer; project code is never included or executed.
- Returns `[]` when no ancestor declares the method, the declared names when one does, and `NULL` when no resolved ancestor declares it and an ancestor is unresolved (the sniff then skips every parameter of the method).
- Private methods, closures, arrow functions and global functions are never inherited.
- Caches lookups per class name, parsed source files per path, and the current file's declarations per token stream (path, object id, fixer loop, token count).
- Names are built from token content, so PHPCS 3 (`T_STRING` + `T_NS_SEPARATOR`) and PHPCS 4 (`T_NAME_*`) give the same result.

#### DrupalRootResolver

Turns the `drupalRoot` property into an absolute Drupal root or `NULL`:
- `FALSE` turns discovery off. A non-blank string is a path, resolved with `realpath()` from the working directory; a path without `core/lib/Drupal.php` throws a `RuntimeException`, which PHPCS reports as `Internal.Exception` on the file (as for an invalid `format`).
- Any other value (`NULL`, empty, `TRUE`) detects the root as the parent of the `drupal/core` install path from `Composer\InstalledVersions`, kept only when it holds `core/lib/Drupal.php`.
- The `drupal/core` lookup is an injectable closure, so tests can point it at `tests/Fixtures/Drupal/core`.

#### DrupalNamespaceMap

Maps `Drupal\<extension>\` to `<extension>/src` and `Drupal\Tests\<extension>\` to `<extension>/tests/src`:
- Scans `core/{modules,profiles,themes}`, `{modules,profiles,themes}` and `sites/*/{modules,profiles,themes}` recursively for `*.info.yml`, the same directories as Drupal's PHPUnit bootstrap. A later directory wins for a duplicate machine name (core < root < sites).
- Skips hidden directories and the directories Drupal's extension discovery never enters (`src`, `vendor`, `node_modules`, `fixtures`, ...); scans `tests` for test modules and `config` for core's `config` module.
- Follows symlinks, records real paths and stops at directories already visited, so symlink cycles end.
- Scans lazily on the first `Drupal\<extension>\<class>` lookup, once per instance; other namespaces return `NULL` without scanning.
- Namespaces outside extensions (core's `Drupal\KernelTests\`, `Drupal\Tests\` in `core/tests`) are left to Composer.

#### LocalVariableNamingSniff

Enforces configurable naming convention for **local variables** in functions, methods and the file scope.

**Public property:** `$fixCommentTypes` - comma-separated comment types that the fixer updates: `doc` (default) and `inline`

**What gets checked:**
- ✅ Local variables inside function/method bodies, including variables a closure uses without importing them
- ❌ Parameters of functions, methods, closures and arrow functions, including uses imported with `use` or captured by arrow functions (handled by ParameterNaming)
- ❌ Class properties (not enforced)
- ❌ Reserved PHP variables and names with a leading underscore

When it renames a variable, the fixer also updates the comments directly before a use, limited to the types in `$fixCommentTypes`.

**Error codes:**
- `DrevOps.NamingConventions.LocalVariableNaming.NotSnakeCase` (when format='snakeCase')
- `DrevOps.NamingConventions.LocalVariableNaming.NotCamelCase` (when format='camelCase')

#### ParameterNamingSniff

Enforces configurable naming convention for **function/method parameters**.

**What gets checked:**
- ✅ Parameters of functions, methods, closures, arrow functions and anonymous class methods (in signature only)
- ❌ Local variables (handled by LocalVariableNaming)
- ❌ Parameters whose name an ancestor class, interface or trait declares for the same method (renamed and extra parameters are checked; interface and abstract declarations are checked unless they redeclare an ancestor method)
- ❌ Promoted constructor properties
- ❌ Reserved PHP variables and names with a leading underscore

The fixer renames the parameter in the signature, in the body, in the `@param` tag (`fixDocblockParam()`) and in the doc comments directly before its uses. It also renames the named arguments that `NamedArgumentFinder` returns, in the same changeset as the variable. When the finder returns `NULL`, the sniff calls `addError()`. Named arguments in other files stay unchanged.

**Error codes:**
- `DrevOps.NamingConventions.ParameterNaming.NotSnakeCase` (when format='snakeCase')
- `DrevOps.NamingConventions.ParameterNaming.NotCamelCase` (when format='camelCase')

#### NamedArgumentFinder

`find()` returns the positions of the named arguments that pass a parameter, or `NULL` when a rename could break a call:
- `resolveCall()` resolves each call 1 time to the functions of the file that it can reach, and marks whether the call certainly reaches them. `NULL` means that the call can reach any function.
- `isReached()` reads that result: `TRUE` (the call reaches the function), `FALSE` (it reaches another function) or `NULL` (unknown). 1 unknown call with the old name makes `find()` return `NULL`.
- Resolves function names, `$this`, `self`, `static`, `parent`, class names, `new` and attributes against the declarations in the file. `ClassLikeParser` resolves the names, so both PHP_CodeSniffer versions give the same result.
- These calls can reach every method with the called name:
  - A method call on any other expression
  - A call that depends on a class or an ancestor outside of the file
  - A call on a class that the file declares 2 times or in a condition
  - A call on `$this`, `self`, `static` or `parent` in a closure or an arrow function, because `Closure::bind()` can change the object and the scope
  - A call with `::` of a method that isn't visible at that position, such as a private method in a function that a method declares
  - A call on `parent` in a trait
  - An attribute, when the file uses `getArguments()`
- These calls can reach any function: a call through a variable or another expression, `call_user_func()` and the other functions and methods that forward arguments. A forwarding method counts as such unless the file declares the called method.
- `isPassed()` checks if a call gets the function as a callable. A callable belongs to the innermost call that contains it (`TRUE`). An outer call can only get it as the result of the inner call (`FALSE`). A named argument is unknown in both cases. An unpacked array is strict only for the innermost call, so `g(...array_map(fn($orderId) => 1, $a))` keeps the auto-fix unless the file has the old name elsewhere.
- An alias or a visibility in a trait use makes every call of that name unknown.
- A call on `$this` or `static`, and on `self` in a trait, can reach the method of every descendant in the file, including the methods that a descendant gets from a trait. A class with an unknown parent counts as a possible descendant. When the file has `class_alias`, such a call can reach every method with the name. Child classes in other files don't count.
- A call that unpacks an array returns `NULL` when it reaches the function or can reach it by its name. `isList()` exempts an array literal that shows only integer keys. The same applies to the array of `call_user_func_array()`.
- `isUnknown()` finds the calls that only code outside of the file can link to the function: a call of an unknown function, and `new Name()` or `parent::__construct()` for the constructor of an unrelated class. `findInstantiatedClasses()` returns the related classes: the named class, its descendants and their ancestors in the file. There are none when the file doesn't declare the class. When such a call unpacks an array, `find()` returns `NULL` only when the file has the old name in `$words` or as another named argument. `$words` holds string text, names, properties and enum cases.
- `$hasHiddenCalls` marks a file with `eval()`, with the name of a forwarding function in a string or an import, or with an unpacked array in a string. The old name elsewhere in such a file makes `find()` return `NULL`.
- `isCalledInString()` finds an interpolated expression with parentheses and the old name, and one that calls the function with arguments that aren't clearly positional. `find()` then returns `NULL`. `readExpressions()` finds the end of an expression without parsing it. An expression with an unclear end, such as one with a comment, takes the rest of the string, so some harmless strings are reported too.
- Skips `ClassLikeParser::EMPTY_TOKENS` next to every token it compares, so a comment of any kind can be inside a call. `DataProviderFinder` uses the same list.
- `hasCompleteTokens()` checks that every bracket, named argument and string is complete. For unfinished code, `find()` returns `NULL` and reads no call. The other methods can rely on closing brackets.
- A call that passes the new name to the function returns `NULL`.
- A variadic parameter keeps the names of the arguments it collects. Its own rename changes no arguments, and a function that has one is also checked for the new name.
- Indexes the file 1 time for each token stream (file, fixer loop, token count), and splits the arguments of each call 1 time.

#### DataProviderFinder

Returns the names of the data providers of a method, keyed by the position of the token that holds each name, in source order. The 3 data provider sniffs use it:
- Walks back from the `function` token over modifiers, comments, attributes and docblocks, and stops at any other token, so a docblock or an attribute of another member never counts. Only the last docblock counts, as in PHP.
- Reads every `@dataProvider` tag and every `DataProvider` attribute, including several attributes in 1 group. A short or qualified attribute name matches on its last segment, without resolving imports. A fully qualified name must be PHPUnit's class.
- Skips external providers (`ClassName::methodName`) and attribute arguments that aren't a single string literal.
- `hasUnknownName()` checks if a method has a `DataProvider` or `DataProviderExternal` attribute with a method name that is missing, isn't a single string literal or has a backslash.
- Repeats a name that the method gives more than once. Callers remove duplicates.

#### TestClassDetector

Decides whether the 3 data provider sniffs check a class. `isTestClass()` takes the position of a class token or of a token in a class body, and checks that class. In nested classes, it checks the innermost named class:
- Returns `TRUE` when the class name ends with `Test` or `TestCase`, or when the parent name ends with `TestCase`.
- Reads the parent name with `ClassLikeParser::readExtendedNames()`, so a short, qualified, fully qualified or relative name gives the same result on PHPCS 3 and 4.
- Compares the parent name as written, without resolving imports.
- Returns `FALSE` outside of a class, such as in a function or a trait that follows a test class.

#### DataProviderPrefixSniff

Enforces that a data provider name starts with `$prefix` (default: `dataProvider`). Error code: `DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix`.
- `findDataProviders()` collects the names that `DataProviderFinder` returns for every function, keyed by token position. The cache belongs to 1 token stream (file, fixer loop, token count), because a fix moves the tokens.
- The report compares names exactly. The rename ignores letter case, as PHP does for method names.
- `findRenames()` collects the declaration, the annotations, the attributes and the calls on `$this`, `self` and `static` in the class. The fixer applies them as 1 changeset. A string counts as an attribute name only at a position that the finder returned, so the lookup and the rename always agree.
- `findRenames()` returns `NULL` in the following cases, and the sniff then calls `addError()` instead of `addFixableError()`:
  - Another method in the class has the new name or would get it.
  - Another class in the file names the provider without declaring it.
  - A related class-like in the file declares a method with the old name, the new name or a name that would become the new name.
  - The adaptations of a trait `use` in the file have the old or the new name.
  - The file refers to the provider in any other way, such as `ATest::provideUser()`, a callable array, `#[DataProviderExternal]` or an annotation with more than the name.
  - A string, a heredoc or a nowdoc in the file has the old name after `->`, `?->` or `::`. A string, or a line of it, that holds only the name counts too. The name within other text doesn't.
  - `DataProviderFinder::hasUnknownName()` returns `TRUE` for a method in the file.
  - The file imports `DataProvider` or `DataProviderExternal` with an alias, because `DataProviderFinder` doesn't resolve imports.
- `findRelatedClasses()` returns the ancestors and the descendants of a class in the file, and the other ancestors of these descendants. `ClassLikeParser` reads the names. Class-likes that share only an ancestor aren't related. A relation through a class in another file or through `class_alias()` isn't found.

#### DataProviderMatchesTestNameSniff

Enforces that a data provider name ends with the test name without its `test` prefix. Checks every provider that `DataProviderFinder` returns. Reports on the test method, 1 time for each provider, and has no fixer. Error code: `DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName`.

#### DataProviderOrderSniff

Enforces that a data provider appears `after` (default) or `before` its test, as set in `$providerPosition`. Compares a shared provider with the first test that uses it. Reports on the provider method and has no fixer. Error codes:
- `DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest` (when providerPosition='after')
- `DrevOps.TestingPractices.DataProviderOrder.ProviderAfterTest` (when providerPosition='before')

### PHPCS Standard Registration

The standard is registered through these parts:
1. `composer.json` declares `type: "phpcodesniffer-standard"`
2. `extra.phpcodesniffer-standard` specifies the standard name: `"DrevOps"`
3. `dealerdirect/phpcodesniffer-composer-installer` plugin handles registration
4. Standard definition in `src/DrevOps/ruleset.xml` references the sniffs

Verify installation with: `vendor/bin/phpcs -i` (should list "DrevOps")

### Testing Strategy

This project uses **2 complementary testing approaches**:

#### 1. Unit Tests (1385 tests, 1753 assertions, 100% coverage)

Tests are organized by class hierarchy:

**AbstractVariableNamingSniffTest.php**
- Tests all shared base class methods using reflection
- Tests: `isSnakeCase()`, `toSnakeCase()`, `isCamelCase()`, `toCamelCase()`, `isValidFormat()`, `toFormat()`, `isReserved()`, `hasLeadingUnderscore()`, `register()`, `getParameterNames()`, `findParameterListOwner()`, `findEnclosingFunction()`, `findDeclaringFunction()`, `capturesVariable()`, `isParameter()`, `isProperty()`, `isPromotedProperty()`, `isStaticPropertyAccess()`, `isInheritedParameter()`
- Tests renames with `fixCode()`
- Each test uses concrete sniff instances (LocalVariableNamingSniff or ParameterNamingSniff) to access protected methods

**LocalVariableNamingSniffTest.php**
- Tests sniff-specific logic: error code constant and `process()` method
- Configured to run only LocalVariableNaming sniff in isolation
- Validates that local variables are checked and parameters are skipped

**ParameterNamingSniffTest.php**
- Tests sniff-specific logic: error code constant, `register()` and `process()` method
- Configured to run only ParameterNaming sniff in isolation
- Validates that parameters are checked and local variables are skipped
- Includes tests for inherited parameter detection, with `drupalRoot` set on the ruleset's sniff instance

**DataProviderPrefixSniffTest.php**, **DataProviderMatchesTestNameSniffTest.php** and **DataProviderOrderSniffTest.php**
- Test each data provider sniff: test class detection, provider lookup and `process()`
- Share the class headers in `UnitTestCase::dataProviderProcessChecksTestClass()` with `TestClassDetectorTest`
- `DataProviderPrefixSniffTest` also tests renames with `fixCode()`

**ClassLikeParserTest.php** and **InheritanceResolverTest.php**
- Cover namespaces, imports, name resolution, every class-like kind, same-file, reflected, Composer-located and Drupal-located ancestors, unresolved ancestors, cycles and caching
- `InheritanceResolver` accepts a source locator closure, so tests can point class names at fixture files, and a Drupal root, so tests can point it at `tests/Fixtures/Drupal`

**NamedArgumentFinderTest.php**
- Runs the ParameterNaming fixer with `fixCode()` for calls that it can resolve, and checks that a file with an unknown call has no fixable violation

**DrupalNamespaceMapTest.php** and **DrupalRootResolverTest.php**
- `DrupalNamespaceMapTest` builds a Drupal root per data set in a `LocationsTrait` workspace, which also covers symlinked extensions, symlink cycles, unreadable directories (skipped when permissions aren't enforced) and the single lazy scan
- `DrupalRootResolverTest` switches the working directory to the project root, so relative `drupalRoot` paths resolve the same way everywhere

**Key testing patterns:**
- Use PHP reflection to test protected methods
- Use `processCode()` helper to simulate PHPCS token processing
- Use `fixCode()` helper to run the fixer and return the fixed code
- Use `findVariableToken()` (with an optional occurrence), `findTokenByCode()` (with an optional occurrence), `findFunctionToken()` and `findFunctionTokenByName()` helpers to locate tokens
- Lookups that return a token position are asserted with `assertFunctionLookup()`, which takes the expected token as a `[code, occurrence]` pair
- Each concrete sniff test overrides `setUp()` to configure specific sniff isolation

#### 2. Functional Tests

**LocalVariableNamingSniffFunctionalTest.php**
- Run actual `phpcs` commands as external processes
- Test complete PHPCS integration with JSON output parsing
- Verify LocalVariableNaming sniff detection and error codes

**ParameterNamingSniffFunctionalTest.php**
- Run actual `phpcs` commands as external processes
- Test complete PHPCS integration with JSON output parsing
- Verify ParameterNaming sniff detection and error codes
- Drupal discovery tests write a ruleset that sets `drupalRoot` on the standard and pass its path to `runPhpcs()`; `runPhpcsJson()` returns the violations for assertions that can't match whole messages

**DataProviderPrefixSniffFunctionalTest.php**, **DataProviderMatchesTestNameSniffFunctionalTest.php** and **DataProviderOrderSniffFunctionalTest.php**
- Verify detection and error codes of the data provider sniffs
- `DataProviderPrefixSniffFunctionalTest` also runs `phpcbf` and verifies safe and unsafe renames

**VariableRenameFunctionalTest.php**
- Runs `phpcbf` and verifies that it renames every use of a variable or none of them

**NamedArgumentRenameFunctionalTest.php**
- Runs a file with PHP, fixes it with `phpcbf`, runs the fixed file and compares the 2 outputs
- Verifies that `phpcbf` keeps a file with a call that it can't resolve

**ReleaseDrafterConfigTest.php** and **RenovateConfigTest.php**
- Verify the title escapes in `.github/release-drafter.yml` and the update types that `renovate.json` leaves for a maintainer

Tests include:
- Confirms violations are detected with correct error codes
- Confirms correct exclusions, such as properties and inherited parameters
- Validates clean code passes without errors

**Test fixtures:**
- `tests/Fixtures/VariableNaming.php` - Contains intentional violations
- `tests/Fixtures/CommentVariableNaming.php` - Variable names in comments before their uses
- `tests/Fixtures/ParameterDocblockMismatch.php` - Parameters with `@param` tags to fix
- `tests/Fixtures/AttributedProperties.php` and `tests/Fixtures/AttributedPropertiesComplex.php` - Properties with attributes
- `tests/Fixtures/DataProvider*.php` - Valid and invalid files for each data provider sniff. `DataProviderLookup.php` has every form that names a provider and is checked by the match and order sniffs. `DataProviderPrefixForms.php` has the forms for the prefix sniff. `DataProviderQualifiedParent.php` has classes with a qualified and a fully qualified parent name and is checked by all 3 sniffs
- `tests/Fixtures/InheritedParameters.php` - Same-file ancestors: interfaces, abstract classes, renamed and extra parameters
- `tests/Fixtures/InheritedParametersCrossFile.php` - Ancestors in other files, a PHPCS interface, internal classes, an enum, an anonymous class and an unresolved parent
- `tests/Fixtures/Inheritance/` - One ancestor per file, autoloaded through the `autoload-dev` PSR-4 mapping so Composer can locate them
- `tests/Fixtures/Drupal/` - A minimal Drupal root: a core module class and test class, a contrib interface, a module duplicated in `modules/contrib` and `sites/default/modules`, and the checked `my_module` file. Excluded from the `autoload-dev` classmap (`exclude-from-classmap`), so only `DrupalNamespaceMap` locates its classes, and from PHPStan analysis (still scanned, so tests can reference its classes with `::class`)
- `tests/Fixtures/NestedFunctionParameters.php` - Closures, arrow functions and anonymous class methods: parameters, `use` imports, arrow function captures, shadowing and locals of nested functions
- `tests/Fixtures/Valid.php` - Clean code for positive testing
- Fixtures are excluded from linting in `phpcs.xml` and `rector.php`
- No fixture filename ends in `Test.php`, as PHPUnit would load it as a test
- `runPhpcbf()` fixes a copy that keeps the `.php` extension, because PHPCS 3 skips files without a known extension

**Coverage:**
- Line coverage: 100% (1377/1377 lines covered)
- Reports: `.logs/.coverage-html/index.html` and `.logs/cobertura.xml`

### Code Quality Tools

1. **PHPCS** - Code style checking (Drupal standard + strict types)
   - Project's `phpcs.xml` uses Drupal base + `Generic.PHP.RequireStrictTypes` + this standard
   - Relaxes array line length and function comment rules for test files
2. **PHPStan** (Level 9) - Static analysis with strict type checking
3. **Rector** - Automated refactoring and code modernization targeting PHP 8.3+
4. **PHPUnit 12** - Testing framework with coverage reporting

### Key Technical Details

- **PHP Version:** Requires PHP 8.3+ (composer.json)
- **Namespace:** `DrevOps\` for sniff classes, `DrevOps\PhpcsStandard\Tests\` for tests
- **Autoloading:** PSR-4 autoloading for both source and tests
- **Strict Types:** All PHP files must declare `strict_types=1`
- **Standard Name:** "DrevOps" (registered through a Composer plugin)
- **Test Coverage:** Reports generated in `.logs/.coverage-html/` and `.logs/cobertura.xml`

## PHPCS Sniff Development Guidelines

When implementing or modifying sniffs:

1. Place sniff classes in `src/DrevOps/Sniffs/` following PHPCS naming conventions
   - Format: `CategoryName/SniffNameSniff.php`
   - Example: `NamingConventions/LocalVariableNamingSniff.php`
2. Consider using abstract base classes for shared functionality across related sniffs
3. Implement the `Sniff` interface from `PHP_CodeSniffer\Sniffs\Sniff`
4. Use `declare(strict_types=1);` at the top of all PHP files
5. Register tokens in `register()` method (return array of T_* constants)
6. Process tokens in `process(File $phpcsFile, $stackPtr)` method
7. Use `addFixableError()` for violations that can be auto-fixed with phpcbf
8. Mark auto-fix code blocks with `@codeCoverageIgnore`, and test the fix with `fixCode()` in a unit test and `runPhpcbf()` in a functional test
9. Create both unit tests and functional tests:
   - Unit tests for internal method logic using reflection
   - Functional tests for complete PHPCS integration
   - Organize tests by class hierarchy (abstract base tests separate from concrete tests)
10. Create fixture files in `tests/Fixtures/` with intentional violations
11. Follow error code naming: `StandardName.Category.SniffName.ErrorName`
    - Examples:
      - `DrevOps.NamingConventions.LocalVariableNaming.NotSnakeCase`
      - `DrevOps.NamingConventions.LocalVariableNaming.NotCamelCase`
      - `DrevOps.NamingConventions.ParameterNaming.NotSnakeCase`
      - `DrevOps.NamingConventions.ParameterNaming.NotCamelCase`

## CI/CD

Every workflow starts from `permissions: {}` and grants permissions per job. Give any new job its own `permissions` block.

GitHub Actions workflow (`test-php.yml`) runs on:
- Push to `main` branch
- Pull requests to `main` or `feature/**` branches
- Manual workflow dispatch

Matrix: PHP 8.3, 8.4, 8.5, 8.6 x PHPCS 3, 4 x deps `normal`, `lowest` x `ubuntu-latest`. Jobs are named `PHP <php>, PHPCS <phpcs>, Deps <deps>, <os>`, and the `main` ruleset requires each name, so a matrix change needs a ruleset refresh.
- PHPCS 3 legs require `squizlabs/php_codesniffer:^3.10` and `drupal/coder:^8.3.31`; PHPCS 4 legs require `^4` and `^9.0.1`
- `lowest` legs run `composer update --prefer-lowest --prefer-stable`, which tests the lowest versions the whole dependency graph allows (PHPCS 3 resolves to 3.13.0 through `drupal/coder` 8.3.31, not the `^3.10` floor)
- Composer runs with `--no-scripts`; PHP 8.5 and 8.6 add `--ignore-platform-req=php+`

Workflow steps:
1. Composer validation and normalization check
2. Code standards check (`composer lint`, PHP 8.4 `normal` legs only) - can continue on error through the `CI_LINT_IGNORE_FAILURE` variable
3. Tests with coverage (`composer test-coverage`)
4. Coverage threshold check (`CI_CODE_COVERAGE_THRESHOLD` variable, default 80) and a sticky PR comment, on the PHP 8.4, PHPCS 4, `normal` leg
5. Upload coverage artifacts
6. Upload results to Codecov (test results + coverage reports) from the same leg as step 4

Other workflows:
- `audit.yml` - OpenSSF Scorecard (not on pull requests), CodeQL on the workflows and Semgrep `p/php`, uploaded to code scanning
- `draft-release-notes.yml` - Release Drafter keeps a draft release for the next version
- `assign-author.yml` - assigns the pull request author

### Releasing

`RELEASING.md` describes the release: publish the Release Drafter draft with a bare version tag (`1.2.3`, no `v`) on `main`. A release attaches no assets; Packagist reads the tag. Update `RELEASING.md` in the same change as any release workflow. `SECURITY.md` holds the security policy and the release verification steps.

### Updating from the template

This project was created from [Scaffold](https://getscaffold.dev). To update it, find the latest release with `gh release view --repo AlexSkrypnyk/scaffold --json tagName --jq .tagName`, fetch `https://raw.githubusercontent.com/AlexSkrypnyk/scaffold/refs/tags/TAG/.scaffold/skills/update-consumer-scaffold/SKILL.md` for that tag into `.claude/skills/update-consumer-scaffold/` (git-ignored) and follow it. The project layout diverges from the template (`tests/` rather than `tests/phpunit/`, the PHPCS matrix dimension), so port template changes file by file rather than rerunning `install.sh` over the tree.

## Code Style Conventions

- Use snake_case for local variables and method parameters
- Use camelCase for method names and class properties
- Strict types declaration required in all files: `declare(strict_types=1);`
- Follow Drupal coding standards with added strict type requirements
- Single quotes for strings (double quotes when containing single quotes)
- Files must end with a newline character
