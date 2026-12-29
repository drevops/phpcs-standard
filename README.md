<p align="center">
  <a href="" rel="noopener">
  <img width=200px height=200px src="logo.png" alt="DrevOps PHP_CodeSniffer Standard logo"></a>
</p>

<h1 align="center">DrevOps PHP_CodeSniffer Standard</h1>

<div align="center">

[![GitHub Issues](https://img.shields.io/github/issues/drevops/phpcs-standard.svg)](https://github.com/drevops/phpcs-standard/issues)
[![GitHub Pull Requests](https://img.shields.io/github/issues-pr/drevops/phpcs-standard.svg)](https://github.com/drevops/phpcs-standard/pulls)
[![Test PHP](https://github.com/drevops/phpcs-standard/actions/workflows/test-php.yml/badge.svg)](https://github.com/drevops/phpcs-standard/actions/workflows/test-php.yml)
[![codecov](https://codecov.io/gh/drevops/phpcs-standard/graph/badge.svg?token=7WEB1IXBYT)](https://codecov.io/gh/drevops/phpcs-standard)
![GitHub release (latest by date)](https://img.shields.io/github/v/release/drevops/phpcs-standard)
![LICENSE](https://img.shields.io/github/license/drevops/phpcs-standard)
![Renovate](https://img.shields.io/badge/renovate-enabled-green?logo=renovatebot)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/drevops/phpcs-standard/badge)](https://scorecard.dev/viewer/?uri=github.com/drevops/phpcs-standard)
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/17938/badge)](https://www.bestpractices.dev/projects/17938)

[![Vortex Ecosystem](https://img.shields.io/badge/%F0%9F%8C%80-Vortex%20Ecosystem-2C5A68?style=for-the-badge&labelColor=65ACBC)](https://github.com/drevops/vortex)
</div>

---
This [PHP_CodeSniffer](https://github.com/squizlabs/PHP_CodeSniffer) standard is for PHP developers who want consistent names in their code and PHPUnit tests. Follow this page to install it, run it and configure its sniffs. The sniffs check:
- The names of local variables and parameters, in `snakeCase` or `camelCase`
- The names of PHPUnit data providers, and their position before or after the tests that use them

## Installation

The standard needs PHP 8.3 or later. It works with PHP_CodeSniffer 4, and with PHP_CodeSniffer 3 from version 3.10. To install it, run the following command in your project's root:

```bash
composer require --dev drevops/phpcs-standard
```

The [phpcodesniffer-composer-installer](https://github.com/PHPCSStandards/composer-installer) plugin registers the standard with PHP_CodeSniffer. Confirm that `vendor/bin/phpcs -i` lists `DrevOps`.

## Usage

To check your code or fix it, run these commands:

```bash
# Check code
vendor/bin/phpcs --standard=DrevOps path/to/code

# Auto-fix
vendor/bin/phpcbf --standard=DrevOps path/to/code
```

## Configuration

To use every sniff of the standard, create `phpcs.xml` in your project's root:

```xml
<?xml version="1.0"?>
<ruleset name="Project Standards">
  <rule ref="DrevOps"/>
  <file>src</file>
  <file>tests</file>
</ruleset>
```

To use only some of the sniffs, list the ones you want:

```xml
<ruleset name="Custom Standards">
  <!-- Naming Conventions -->
  <rule ref="DrevOps.NamingConventions.LocalVariableNaming"/>
  <rule ref="DrevOps.NamingConventions.ParameterNaming"/>

  <!-- Testing Practices -->
  <rule ref="DrevOps.TestingPractices.DataProviderPrefix"/>
  <rule ref="DrevOps.TestingPractices.DataProviderMatchesTestName"/>
  <rule ref="DrevOps.TestingPractices.DataProviderOrder"/>
</ruleset>
```

### Configure naming convention

`LocalVariableNaming` and `ParameterNaming` enforce `snakeCase` by default. To enforce `camelCase`, set `format` on both:

```xml
<ruleset name="Custom Standards">
  <rule ref="DrevOps.NamingConventions.LocalVariableNaming">
    <properties>
      <property name="format" value="camelCase"/>
    </properties>
  </rule>

  <rule ref="DrevOps.NamingConventions.ParameterNaming">
    <properties>
      <property name="format" value="camelCase"/>
    </properties>
  </rule>
</ruleset>
```

### Auto-fix variable names

`phpcbf` renames a variable or a parameter together with its uses in the same scope, including uses in double-quoted strings and heredocs. The scope includes the closures that import the variable and the arrow functions that capture it. For a parameter, `phpcbf` also renames the named arguments of calls in the same file. When `$orderId` becomes `$order_id`, `processOrder(orderId: 1)` becomes `processOrder(order_id: 1)`.

A violation is reported without an auto-fix in these cases:

- The new name is reserved, already used by another variable in the scope or also the new name of another variable in the scope.
- The scope can reach the variable by name with `global`, `compact()`, `extract()`, `get_defined_vars()` or a variable variable such as `$$name`.
- An expression inside a string could refer to a static property or to literal text.
- A call in the file passes the parameter by name, and the sniff can't tell which function it reaches. Examples are `$order->process(orderId: 1)` and a closure called through a variable.
- A call in the file could unpack an array into the function, and the array isn't a literal list. Examples are `processOrder(...$values)`, and `$this->log->write(...$values)` in a class with its own `write()`.
- A call in the file unpacks an array into an unknown function, such as `$callback(...$values)`, or into a constructor outside of the file, such as `new ArrayObject(...$values)`, and the old name appears elsewhere in the file, for example as a property or in a string.
- A string in the file has an expression that calls the function with more than plain arguments, or that has a call and the old name, such as `"{$this->process(orderId: 1)}"`.
- The old name appears elsewhere in the file, and the file uses `eval()`, or passes an array to `call_user_func_array()` or a reflection method such as `invokeArgs()`, directly or through its name in a string.
- A call in the file already passes the new name to the function.
- The code is unfinished: a bracket or a string has no end.

`phpcbf` leaves named arguments in other files unchanged. After it renames `$orderId` to `$order_id`, change calls such as `processOrder(orderId: 1)` in those files yourself. It also doesn't see child classes in other files. If such a class overrides `process()` with another parameter name, check calls such as `$this->process(orderId: 1)` too.

PHPUnit passes a data set with string keys as named arguments. After the rename, also change the keys in data providers and attributes, such as `['orderId' => 1]` and `#[TestWith(['orderId' => 1])]`. `phpcbf` leaves them unchanged in every file, including the file of the test.

`phpcbf` also renames the variable in some comments:

- For a parameter, it updates the `@param` tag and the doc comment directly before a use.
- For a local variable, it updates the doc comment directly before a use.

A comment directly before a use stays unchanged when it names more than 1 variable.

To also update `//`, `#` and `/* */` comments directly before a use of a local variable, add `inline` to the `fixCommentTypes` property of `LocalVariableNaming`. The default is `doc`:

```xml
<rule ref="DrevOps.NamingConventions.LocalVariableNaming">
  <properties>
    <property name="fixCommentTypes" value="doc,inline"/>
  </properties>
</rule>
```

## `LocalVariableNaming`

Checks the names of local variables against the configured `format`.

**With `snakeCase` (default):**
```php
function processOrder() {
    $order_id = 1;        // ✓ Valid
    $orderId = 1;         // ✗ Error: NotSnakeCase
}
```

**With `camelCase`:**
```php
function processOrder() {
    $orderId = 1;         // ✓ Valid
    $order_id = 1;        // ✗ Error: NotCamelCase
}
```

Excludes:
- Parameters, including their uses in closures that import them with `use` and in arrow functions (handled by `ParameterNaming`, see [Closures and arrow functions](#closures-and-arrow-functions))
- Class properties (not enforced)
- Reserved variables: `$this`, `$argc`, `$argv` and PHP's superglobals, such as `$_GET`
- Variables with a leading underscore, such as `$_unused`

### Error codes

- `DrevOps.NamingConventions.LocalVariableNaming.NotSnakeCase` (when `format="snakeCase"`)
- `DrevOps.NamingConventions.LocalVariableNaming.NotCamelCase` (when `format="camelCase"`)

### Ignore

```php
// phpcs:ignore DrevOps.NamingConventions.LocalVariableNaming.NotSnakeCase
$myVariable = 'value';
```

## `ParameterNaming`

Checks the names of parameters of functions, methods, closures and arrow functions against the configured `format`.

**With `snakeCase` (default):**
```php
function processOrder($order_id, $user_data) {  // ✓ Valid
function processOrder($orderId, $userData) {    // ✗ Error: NotSnakeCase
```

**With `camelCase`:**
```php
function processOrder($orderId, $userData) {    // ✓ Valid
function processOrder($order_id, $user_data) {  // ✗ Error: NotCamelCase
```

Excludes:
- Parameters whose name an ancestor declares for the same method (see [Inherited parameters](#inherited-parameters))
- Promoted constructor properties
- Reserved variables and variables with a leading underscore, as in `LocalVariableNaming`

### Closures and arrow functions

Parameters of closures, arrow functions and anonymous class methods are checked on their signature, the same way as function parameters.

A closure takes a parameter from the enclosing scope when it lists the parameter in `use`. An arrow function captures the enclosing scope automatically. `LocalVariableNaming` skips those uses, so you get 1 error per parameter, on its declaration.

A closure without `use` starts with an empty scope, and so does an anonymous class method. A variable there with the parameter's name is a separate local variable, so `LocalVariableNaming` checks it.

```php
function applyDiscount(array $prices, float $discountRate) {  // ✗ Error: NotSnakeCase
    $apply = fn($unitPrice) => $unitPrice * $discountRate;    // ✗ Error on $unitPrice only

    $describe = function () use ($discountRate) {             // ✓ Skipped: imported parameter
        return $discountRate * 100;
    };

    $forgotten = function () {
        return $discountRate;                                 // ✗ Error: a local of this closure
    };
}
```

### Inherited parameters

A parameter is skipped when an extended class, an implemented or extended interface, or a used trait declares the same method with a parameter of the same name. Keeping that name means named arguments written against the ancestor keep working. Every other parameter is checked, including interface and abstract methods that declare a signature for the first time.

```php
interface Notifier {
    public function send(string $recipientEmail);              // ✗ Error: NotSnakeCase
}

class EmailNotifier implements Notifier {
    public function send(string $recipientEmail) {}            // ✓ Skipped: declared by Notifier
    public function queue(string $recipientEmail) {}           // ✗ Error: NotSnakeCase
}

class SmsNotifier implements Notifier {
    public function send(string $recipientEmail, int $retryCount = 0) {}
    // $recipientEmail is skipped, $retryCount is reported
}
```

Ancestors are looked up in this order:

1. The file being checked.
2. Classes already loaded by PHP_CodeSniffer, such as PHP's built-in classes and interfaces and PHP_CodeSniffer's own `Sniff` interface.
3. Source files that your project's Composer autoloader maps. PHP_CodeSniffer tokenizes these files and never includes them, so none of your code runs.
4. In a Drupal project, source files of modules, profiles and themes, tokenized the same way (see [Drupal projects](#drupal-projects)).

If an ancestor can't be found and none of the ancestors that were found declares the method, all of the method's parameters are skipped. Private methods are always checked, because they can't implement or override an inherited signature.

Results depend on files other than the one being checked. If you run `phpcs` with `--cache`, clear the cache after renaming a parameter in an ancestor.

### Drupal projects

Drupal registers the namespaces of modules, profiles and themes at runtime, so Composer can't find base classes such as `Drupal\views\Plugin\views\field\FieldPluginBase`. `ParameterNaming` maps those namespaces itself. It finds the `*.info.yml` file of each extension under the Drupal root, then maps 2 namespaces:

- `Drupal\<extension>\` to the extension's `src` directory
- `Drupal\Tests\<extension>\` to the extension's `tests/src` directory

```php
namespace Drupal\my_module\Plugin\views\field;

use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

class MyField extends FieldPluginBase {
    public function render(ResultRow $resultRow) {}    // ✗ Error: NotSnakeCase, FieldPluginBase names it $values
    public function formatLabel(string $labelText) {}  // ✗ Error: NotSnakeCase, no ancestor declares formatLabel()
}
```

The search covers the `modules`, `profiles` and `themes` directories in the Drupal root, in `core` and in each `sites/*` directory. It includes submodules and test modules. When 2 extensions share a machine name, the one in `sites/*` wins over the one in the Drupal root, and both win over `core`. Each `phpcs` or `phpcbf` process runs the search at most 1 time, and only when Composer can't find an ancestor in a `Drupal\` namespace.

`ParameterNaming` detects the Drupal root through Composer, so most projects need no configuration. Set `drupalRoot` when the Drupal codebase lives somewhere else:

```xml
<rule ref="DrevOps">
  <properties>
    <property name="drupalRoot" value="other/deeper/folder"/>
  </properties>
</rule>
```

The following table lists the values of `drupalRoot`:

| `drupalRoot` | Behavior |
|---|---|
| Not set | The parent of the `drupal/core` install path. For example, `web/core` gives `web` and `core` gives the project root. Without `drupal/core`, there's no search. |
| A path | Replaces the detected root. A relative path resolves from the working directory. A path without `core/lib/Drupal.php` is reported as an error. |
| `false` | Turns the search off. |

The search covers only the namespaces of extensions. Core's own test base classes, such as `Drupal\KernelTests\KernelTestBase` and `Drupal\Tests\BrowserTestBase`, live in `core/tests`, outside every extension. When a test class extends one of them, `ParameterNaming` skips all the parameters of a method unless it finds the method in another ancestor.

To check those methods, add core's test namespaces to your project's Composer autoload and run `composer dump-autoload`:

```json
"autoload-dev": {
    "psr-4": {
        "Drupal\\Tests\\": "web/core/tests/Drupal/Tests",
        "Drupal\\KernelTests\\": "web/core/tests/Drupal/KernelTests",
        "Drupal\\FunctionalTests\\": "web/core/tests/Drupal/FunctionalTests",
        "Drupal\\FunctionalJavascriptTests\\": "web/core/tests/Drupal/FunctionalJavascriptTests"
    }
}
```

The same works for any other namespace that Composer doesn't map.

### Error codes

- `DrevOps.NamingConventions.ParameterNaming.NotSnakeCase` (when `format="snakeCase"`)
- `DrevOps.NamingConventions.ParameterNaming.NotCamelCase` (when `format="camelCase"`)

### Ignore

```php
// phpcs:ignore DrevOps.NamingConventions.ParameterNaming.NotSnakeCase
function process($legacyParam) {}
```

## `DataProviderPrefix`

Checks that PHPUnit data provider methods start with a prefix, `dataProvider` by default. It checks each method that has its name in a `@dataProvider` annotation or a `#[DataProvider]` attribute in the same file.

```php
class MyTest extends TestCase {
    /**
     * @dataProvider dataProviderUserLogin
     */
    public function testUserLogin($data) {}

    public function dataProviderUserLogin() {  // ✓ Valid
        return [];
    }

    #[DataProvider('providerUserLogout')]
    public function testUserLogout($data) {}

    public function providerUserLogout() {     // ✗ Error: InvalidPrefix
        return [];
    }
}
```

The sniff supports the same provider formats as [`DataProviderMatchesTestName`](#dataprovidermatchestestname).

Excludes:
- External providers (`ClassName::methodName` and `#[DataProviderExternal]`)
- Non-test classes (see [Test classes](#test-classes))

### Configuration

To require a different prefix, change the value of `prefix`. The following example shows the default:

```xml
<rule ref="DrevOps.TestingPractices.DataProviderPrefix">
    <properties>
        <property name="prefix" value="dataProvider"/>
    </properties>
</rule>
```

### Error code

`DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix`

### Ignore

```php
// phpcs:ignore DrevOps.TestingPractices.DataProviderPrefix.InvalidPrefix
public function providerCustom() {}
```

### Auto-fixing

`phpcbf` makes these changes:
- Renames provider methods to use the configured prefix
- Updates the `@dataProvider` annotations, the `#[DataProvider]` attributes and the calls on `$this`, `self` and `static` in the same class

A violation is reported without an auto-fix in these cases:

- Another method in the class has the new name or would get it.
- Another class in the file uses the provider's name and doesn't declare a method with that name.
- A related class, interface or trait in the file has a method with the old or the new name, or a method that would get the new name. A class is related to its parents, interfaces, traits and child classes. It's also related to the other interfaces and traits of its child classes.
- A trait `use` block in the file has the old or the new name, as in `use Users { load as providerCustom; }`.
- The file refers to the provider in any other way. Examples are a callable array, `MyTest::providerCustom()`, `@dataProvider MyTest::providerCustom` and `#[DataProviderExternal]`.
- A string in the file holds only the provider's name, even as an array key, or has the name after `->`, `?->` or `::`, as in `"{$this->providerCustom()}"`.
- A `#[DataProvider]` or `#[DataProviderExternal]` attribute in the file has a method name that isn't a single string, such as a constant.
- The file imports 1 of these attributes with an alias, as in `use PHPUnit\Framework\Attributes\DataProvider as Provider;`.

`phpcbf` leaves references in other files unchanged. When a class in another file uses, overrides or declares the provider, update that class yourself.

## `DataProviderMatchesTestName`

Checks that the name of a data provider ends with the name of its test method, without the `test` prefix. The error appears on the test method, and `phpcbf` doesn't fix it.

```php
class MyTest extends TestCase {
    /**
     * @dataProvider dataProviderUserLogin
     */
    public function testUserLogin($data) {}   // ✓ Valid - provider ends with "UserLogin"

    /**
     * @dataProvider dataProviderLogout
     */
    public function testUserLogout($data) {}  // ✗ Error: InvalidProviderName
                                              //   Expected: ends with "UserLogout"
}
```

Supported formats:
- `@dataProvider` annotations
- `#[DataProvider('methodName')]` attributes, with a short, qualified or fully qualified name

Every provider that the docblock and the attributes of a test method name is checked, so a test with 2 providers can have 2 errors. A name that isn't a single string, such as a constant, is skipped.

Excludes:
- External providers (`ClassName::methodName` and `#[DataProviderExternal]`)
- Methods whose name doesn't start with `test` and an uppercase letter
- Non-test classes (see [Test classes](#test-classes))

### Error code

`DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName`

### Ignore

```php
// phpcs:ignore DrevOps.TestingPractices.DataProviderMatchesTestName.InvalidProviderName
public function testUserLogin($data) {}
```

## `DataProviderOrder`

Checks that data providers appear after the test methods that use them. You can require the opposite order with `providerPosition`. The sniff supports the same provider formats as `DataProviderMatchesTestName`, and `phpcbf` doesn't fix its violations.

```php
class MyTest extends TestCase {
    // ✓ Valid - provider after test (default)
    /**
     * @dataProvider dataProviderUserLogin
     */
    public function testUserLogin($data) {}

    public function dataProviderUserLogin() {
        return [];
    }
}
```

Helper methods between tests and providers are allowed:

```php
class MyTest extends TestCase {
    /**
     * @dataProvider dataProviderUserLogin
     */
    public function testUserLogin($data) {}

    private function helperMethod() {}  // ✓ Allowed

    public function dataProviderUserLogin() {
        return [];
    }
}
```

### Configuration

To require providers before their tests:

```xml
<rule ref="DrevOps.TestingPractices.DataProviderOrder">
    <properties>
        <property name="providerPosition" value="before"/>
    </properties>
</rule>
```

Options:
- `after` (default) - Providers must appear after their test methods
- `before` - Providers must appear before their test methods

### Error codes

- `DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest` - Provider appears before test (when `providerPosition="after"`)
- `DrevOps.TestingPractices.DataProviderOrder.ProviderAfterTest` - Provider appears after test (when `providerPosition="before"`)

### Ignore

```php
// phpcs:ignore DrevOps.TestingPractices.DataProviderOrder.ProviderBeforeTest
public function dataProviderUserLogin() {}
```

## Test classes

The data provider sniffs check a class when its name ends with `Test` or `TestCase`, or when the name of its parent class ends with `TestCase`. The parent name can be short, qualified or fully qualified.

## Contribute

[`CONTRIBUTING.md`](CONTRIBUTING.md) lists the commands that install the dependencies and run the linters and tests. [`RELEASING.md`](RELEASING.md) lists the steps to release a version.

## Security

The standard reads these inputs and runs none of the code in them:

- The files you pass to `phpcs` or `phpcbf`. `phpcbf` writes its fixes back to them.
- The source files of the ancestors that `ParameterNaming` looks up, found through your project's Composer autoloader and the Drupal extension directories. PHP_CodeSniffer tokenizes them.
- The filenames under the Drupal root, to find each extension's `*.info.yml` file. The root comes from the `drupal/core` install path, or from the `drupalRoot` property. Setting `drupalRoot` to `false` turns the scan off. The scan follows symlinked directories, including links that point outside the root.

To report a vulnerability privately, follow [`SECURITY.md`](SECURITY.md). That page also lists the versions that get security fixes.

## License

GPL-3.0-or-later

---
_This repository was created using the [Scaffold](https://getscaffold.dev/) project template_
