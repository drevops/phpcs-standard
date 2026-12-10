# Contributing

Thank you for considering a contribution to this project. Follow this guide to install the dependencies and run the same linters and tests that CI runs on your pull request. Run the commands from the repository root. To release a version, follow [`RELEASING.md`](RELEASING.md).

## PHP

Install the dependencies, then run the linters and the tests:

```bash
composer install
composer lint
composer test
```

To fix the PHP_CodeSniffer and Rector issues that the linters report, run `composer lint-fix`. To write a coverage report to `.logs/`, enable the PCOV or Xdebug extension and run `composer test-coverage`. Xdebug also needs `XDEBUG_MODE=coverage`.

CI runs the tests against PHP_CodeSniffer 3 and 4, and `composer install` resolves to PHP_CodeSniffer 4. To run the tests against PHP_CodeSniffer 3, run these commands in a separate clone, because they change `composer.json`:

```bash
composer require squizlabs/php_codesniffer:^3.10 --no-update --with-all-dependencies
composer require --dev drupal/coder:^8.3.31 --no-update --with-all-dependencies
composer update
composer test
```

## Submit a change

Follow these rules for every pull request:

- Open the pull request against `main`.
- Add tests with every feature and every bug fix. A test for a bug fix fails without the fix.
- Make every required check pass. The `main` branch ruleset blocks the merge until they do.

The `main` branch ruleset requires these checks:

- `PHP <php>, PHPCS <phpcs>, Deps <deps>, ubuntu-latest` from the `Test PHP` workflow. These 16 jobs run PHP 8.3 to 8.6 with PHP_CodeSniffer 3 and 4, on `normal` and `lowest` dependencies.
- `Security` from the `Audit` workflow, which scans the workflows with CodeQL and the PHP code with Semgrep.

To report a security issue, follow [`SECURITY.md`](SECURITY.md) instead of opening a pull request.

## Maintain the project

Only the project's maintainers need the steps in this section.

### Update from the template

To pull the latest infrastructure from the [Scaffold](https://getscaffold.dev) template into this project, ask Claude Code to "update scaffold". Claude Code fetches the `update-consumer-scaffold` skill from the template repository and follows its steps.

### Configure the GitHub repository

To apply the Scaffold repository settings, labels, security settings and rulesets to this project's GitHub repository, run the following command in the project's root directory:

```bash
curl -fsSL https://getscaffold.dev/install.sh | bash -s -- github
```

The command needs [GitHub CLI](https://cli.github.com) and a GitHub token in `SCAFFOLD_GITHUB_TOKEN`. The [GitHub repository setup](https://getscaffold.dev/github) page lists the permissions the token needs. Add `--dry-run` to preview the changes. Add `--no-github-labels-prune` to keep labels outside the Scaffold list.

After the repository is configured, follow [Harden your project](https://getscaffold.dev/harden) for the security steps that only the project's owner can take, such as earning the OpenSSF Best Practices badge.
