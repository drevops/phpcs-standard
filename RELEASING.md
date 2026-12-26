# Releasing

Follow this guide to release a new version of this project. It's for maintainers with the maintain or admin role on the repository. It covers what a release publishes and the steps to publish a version. To change the code, follow [`CONTRIBUTING.md`](CONTRIBUTING.md).

To change how this project releases, follow [Change the release process](#change-the-release-process).

## What a release publishes

A release publishes a version tag and its release notes, and attaches no files. Packagist reads the new tag, and Composer installs the package from it.

A version tag is 3 numbers with an optional suffix, such as `1.2.3` or `1.2.3-rc.1`. Tag only commits on `main`.

The `Draft release notes` workflow keeps a draft release, with notes for every pull request merged into `main` and every commit pushed to it without one.

2 repository settings protect the tag:

- The `tags` ruleset lets only the maintain and admin roles create a tag.
- Release immutability keeps a published release and its tag unchanged.

## Release a version

A release of this project starts on the repository's **Releases** page. Publishing a release creates its tag.

To release a version:

1. In **Settings > General > Releases**, confirm that **Enable release immutability** is on. A release published while it's off stays mutable.
2. On the **Releases** page, click **Edit** on the draft release. Without a draft, click **Draft a new release**.
3. Set the tag to a new version that has no tag yet, such as `1.2.3`. Set the target to `main`. GitHub ignores the target for a tag that already exists.
4. Optional: Edit the release notes.
5. Delete any file attached to the draft. This project attaches none, and anyone with write access can add one.
6. Click **Publish release**. GitHub creates the tag.
7. Confirm that the release page shows the release as **Immutable**.
8. Confirm that [Packagist](https://packagist.org/packages/drevops/phpcs-standard) lists the new version.

## Change the release process

The maintainers decide how this project releases. To change where a release starts or what it publishes, change the workflows in `.github/workflows`.

When the process changes, update this guide in the same pull request as the workflow change. Keep these parts of the guide current:

- Where a release starts, and the commands or buttons that start it
- What a release publishes, and where
- The secrets and settings a release needs
- The checks that confirm a release worked

The [Scaffold release documentation](https://getscaffold.dev/ci/release) explains each release workflow in depth.
