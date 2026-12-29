# Threat model: drevops/phpcs-standard
<!-- threat-model-format: 1 -->

## System
This project is a PHP_CodeSniffer standard that Composer installs as a development dependency. `phpcs` and `phpcbf` load its sniffs on a developer's machine or in a CI job (assumed). The sniffs read PHP source and report naming and data provider violations. The fixers rewrite names in the checked files. The standard runs no service and opens no network connection. A release is a version tag on `main` with no attached files. The Composer archive leaves out `tests/` and the linter configuration files.

## Principals
- P1 Author of checked code: anyone whose PHP source the tool checks, such as a contributor whose pull request runs in CI. Controls: file content, class names, directory names and `*.info.yml` filenames in the checked tree, and the sniff properties that a `phpcs:set` comment in a checked file sets. PHP_CodeSniffer ignores these comments when the consumer passes `--ignore-annotations`. Trusted for: nothing.
- P2 Fork contributor: opens a pull request against this repository. Controls: the pull request's code, title and branch. Trusted for: nothing.
- P3 Upstream publisher: publishes the GitHub Actions, the Semgrep image and the Composer packages that this repository uses. Controls: the content of new versions. Trusted for: versions that are pinned and merged.
- P4 Consumer: runs the tool. Controls: the ruleset, the values it sets for the `format`, `fixCommentTypes`, `drupalRoot`, `prefix` and `providerPosition` properties, the command-line options and the Composer autoloader. Trusted for: everything on their own machine.
- P5 Maintainer: holds the maintain or admin role. Controls: merges, tags, releases and repository settings. Trusted for: releases.

## Assets
- A1 The consumer's machine or CI job: an attacker who runs code there gains its credentials and source.
- A2 The consumer's source code: a wrong rewrite by `phpcbf` changes what the code does.
- A3 The release tag: a malicious tag reaches consumers through Packagist.
- A4 The workflow tokens and `CODECOV_TOKEN`: an attacker gains write access to the repository or sends false coverage reports.

## Wanted
- W1 A check that runs, includes or autoloads the checked code or its ancestors. Where: S1. Why: a pull request author runs code in the consumer's CI job (assumed).
- W2 A fixer that writes anything other than the converted name. Where: S2. Why: it changes the consumer's code (assumed).
- W3 A fork pull request that reaches a write token or a secret. Where: S3. Why: it leads to A3 and A4 (assumed).
- W4 A workflow that runs an unpinned action or image, or a job with a permission it doesn't use. Where: S3. Why: an upstream compromise reaches A3 (assumed).

## Not wanted

## Validation
- V1 A finding names the principal, the input they control and the code path from that input to the harm (assumed).
- V2 `composer test` runs the unit and functional tests. The tests in `tests/Functional` run `phpcs` and `phpcbf` on fixture files.

## Surfaces
### S1 Ancestor resolution
- paths: `src/DrevOps/Helpers/**`, except `src/DrevOps/Helpers/DataProviderFinder.php`, `src/DrevOps/Helpers/NamedArgumentFinder.php` and `src/DrevOps/Helpers/TestClassDetector.php`
- reached by: P1, P4
- input: class names and the `extends`, `implements` and `use` clauses of checked files, `*.info.yml` filenames and the `drupalRoot` property
- invariants:
  - I1 The resolver reads and tokenizes located source files and never includes them. Enforced: `src/DrevOps/Helpers/InheritanceResolver.php` `parseSourceFile`.
  - I2 The resolver reflects only classes that are already loaded, with autoloading off. Enforced: `src/DrevOps/Helpers/InheritanceResolver.php` `reflectDeclaration`.
  - I3 The extension scan visits each real directory once, so a symlink cycle ends. Enforced: `src/DrevOps/Helpers/DrupalNamespaceMap.php` `scanDirectory`.
  - I4 A Drupal root contains `core/lib/Drupal.php`. Enforced: `src/DrevOps/Helpers/DrupalRootResolver.php` `resolve`, `detect`.
- sinks: `file_get_contents()`, `scandir()`

### S2 Sniffs and fixers
- paths: `src/DrevOps/Sniffs/**`, `src/DrevOps/Helpers/DataProviderFinder.php`, `src/DrevOps/Helpers/NamedArgumentFinder.php`, `src/DrevOps/Helpers/TestClassDetector.php`, `src/DrevOps/ruleset.xml`
- reached by: P1, P4
- input: the tokens, comments and class hierarchy of checked files, including the provider names in annotations and attributes, and the sniff properties
- invariants:
  - I5 A name from checked code is escaped before it becomes part of a regular expression. Enforced: `src/DrevOps/Sniffs/NamingConventions/AbstractVariableNamingSniff.php` `renameInToken`, `isAmbiguousInterpolation`, `fixCommentVariable`, `src/DrevOps/Sniffs/NamingConventions/ParameterNamingSniff.php` `fixDocblockParam`, `src/DrevOps/Helpers/NamedArgumentFinder.php` `isCalledInString`, `src/DrevOps/Sniffs/TestingPractices/DataProviderPrefixSniff.php` `isReference`.
  - I6 An unknown `format` value throws an exception. Enforced: `src/DrevOps/Sniffs/NamingConventions/AbstractVariableNamingSniff.php` `isValidFormat`, `toFormat`.
  - I12 A provider name from an annotation or an attribute has its control characters, `#` and square brackets replaced before it reaches a report, unless it equals the name of a method in the class. Enforced: `src/DrevOps/Sniffs/TestingPractices/DataProviderMatchesTestNameSniff.php` `toPrintable`, `src/DrevOps/Sniffs/TestingPractices/DataProviderOrderSniff.php` `validateOrder`.
  - I13 A walk over the ancestors or the descendants of a class visits each class-like at most 1 time, and its result is kept for the file. The cost grows at most with the square of the number of class-likes in the checked file for each method name. The arguments of a call are split 1 time, and the callables in them are read 1 time, so the cost of a call doesn't depend on the number of arrays that it unpacks. Enforced: `src/DrevOps/Helpers/NamedArgumentFinder.php` `findProvidedMethods`, `findReachedMethods`, `findRelatives`, `loadUnpackingCall`, `isPassed`, `isUnknown`.
  - I14 For each provider that it reports, the data provider prefix check scans the tokens of the checked file 1 time and the header of each function 1 more time. It searches past comments only from a name or a keyword, so the cost of a scan grows in proportion to the size of the file. Finding a name among the known providers takes the same time for any number of providers. The class-likes of the file are read 1 time, and the search for the relatives of a class visits each class name at most 2 times. The names are resolved within the checked file, and no other file is read. Enforced: `src/DrevOps/Sniffs/TestingPractices/DataProviderPrefixSniff.php` `process`, `findRenames`, `isMethodName`, `isRenamedTo`, `findRelatedClasses`, `findReachable`.
- sinks: `replaceToken()` of the PHP_CodeSniffer fixer

### S3 CI and release workflows
- paths: `.github/**`, `renovate.json`, `composer.json`
- reached by: P2, P3, P5
- input: pull request code and metadata, tags and new versions of actions, images and packages
- invariants:
  - I7 Every workflow starts from `permissions: {}`, and each job lists its own permissions. Enforced: `.github/workflows/*.yml` `permissions`.
  - I8 Every action and image is pinned to a commit or digest. Enforced: `.github/workflows/*.yml` `uses`, `renovate.json` `pinDigests`.
  - I9 Pull request workflows use the `pull_request` event, never `pull_request_target`. Enforced: `.github/workflows/*.yml` `on`.
  - I10 The checkout step leaves no token in the working copy. Enforced: `.github/workflows/test-php.yml` and `.github/workflows/audit.yml` `persist-credentials`.
  - I11 Renovate leaves major, digest and security updates open for a maintainer. Other updates can merge without a review after 3 days. Enforced: `renovate.json` `minimumReleaseAge`, `vulnerabilityAlerts`, `packageRules`.
- sinks: `contents: write` in `.github/workflows/draft-release-notes.yml`, `pull-requests: write` in `.github/workflows/test-php.yml` and `.github/workflows/assign-author.yml`

## Global invariants
- G1 The standard starts no process and evaluates no string as code. Enforced: `src/DrevOps/**`, which has no `eval()`, `exec()`, `proc_open()` or `unserialize()` call.
