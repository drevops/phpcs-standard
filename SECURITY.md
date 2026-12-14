# Security policy

This page is for anyone who finds a security issue in this project or wants to check that a release came from it.

## Supported versions

Security fixes go into the latest release only. Before you report an issue, confirm that it affects the latest release or `main`.

## Report a vulnerability

Report a vulnerability privately, so it stays hidden until a fix is out. Use either channel:

- Open a [private security advisory](https://github.com/drevops/phpcs-standard/security/advisories/new). The same form opens from **Report a vulnerability** on the repository's **Security** tab.
- Email security@drevops.com.

Keep the details out of public issues, pull requests and discussions.

Include the following in your report:

- The affected version, or the commit on `main`
- What an attacker can do with the issue
- The steps to reproduce it, with a proof of concept when you have one
- Any fix or workaround you know of

## What happens after you report

We reply to every report within 14 days. When we confirm the issue, we agree a disclosure date with you and prepare the fix in a private fork.

We disclose the issue in a GitHub security advisory, published with the release that fixes it. The advisory credits you unless you ask to stay anonymous, and it carries a CVE identifier when the issue needs one.

## Verify a release

Composer installs this package from its version tag, so the tag is what you verify. A release attaches no files.

To verify a release:

1. Confirm that the tag is a bare version, such as `1.2.3`.
2. In a clone of the repository, fetch the current `main` and the tags:

   ```bash
   git fetch origin main --tags
   ```

   A fetch that rejects a tag means your local tag points to another commit. Treat it as a failed check.

3. Confirm that the tagged commit is on `main`. The following command exits with `0` when it is:

   ```bash
   git merge-base --is-ancestor 1.2.3 origin/main
   ```

4. On the release page, confirm that the release shows as **Immutable**. A published immutable release keeps its tag on the same commit.
