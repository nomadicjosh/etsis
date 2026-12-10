# Package and distribute an etSIS module

A module release is a reviewed Composer library plus an operator runbook. Composer distributes code. The institution decides what to install and enable. etSIS does not install packages from its browser, certify third-party publishers, or sandbox their code.

If you are starting from scratch, follow [Build an etSIS module](module-development.md) first.

## Prepare a release

- Include a README, license, changelog, security contact, support period, and the fully qualified PHP entry point. Give the exact module ID, required PHP and host module API versions, tested etSIS versions, and tested databases if you ship schema changes.
- List every duty, who needs it, which data is read or written, and any network destinations, scheduled jobs, exported data, retention rules, and configuration secrets. Explain how to deploy static assets and how to disable the module. If a new duty is needed, define it using the normal permission migration pattern. Institutions assign it deliberately.
- Use a unique Composer package name and module ID. Keep the PHP namespace, module ID, and migration filenames stable once released. Don’t use the Composer `version` field for a package released from Git tags. Keep the tagged library release and the manifest's module version in sync. Change the manifest's API constraint only to reflect host versions you have tested.
- Declare library dependencies in Composer and module dependencies in the manifest. For example, `requires: ['reporting-base' => '^2.1']` means the host must register and enable a module named `reporting-base` at a compatible version. Composer installation alone cannot satisfy runtime enablement. Never make two modules require one another.
- Ship focused source, templates, and reviewed built assets. Exclude development credentials, institutional fixtures, private exports, and unnecessary binaries. Do not include a Composer plugin or installation script merely to enable the module or copy assets. Inspect the contents of the release archive before publishing it.

Run `composer validate --strict` in the package and test a clean install or upgrade in a separate etSIS staging checkout. Verify the exact commit you intend to tag. Use a fresh immutable tag such as `v1.0.0`, and publish release notes with migration and rollback instructions. Publish a new version to correct a bad release instead of moving its tag. Institutions should pin reviewed versions in their deployment lock.

## Choose where to publish

| Audience | Distribution | What the installer does |
| --- | --- | --- |
| One development checkout | Composer path repository | Points the etSIS root at a sibling local package. Useful for iteration. Do not deploy the development path repository. |
| One institution or approved partners | Private Git VCS repository or private Composer registry | Configures the repository and credentials on the consuming side, then requires a reviewed tag. |
| Any etSIS institution | Public VCS and Packagist | Verifies the publisher and requires the approved package version. Discovery is not a security endorsement. |

For a **private VCS release**, push the reviewed tag to the private repository. In a clean staging etSIS root, configure the repository and add the package. Substitute your actual Git URL and package name.

```sh
composer config repositories.analytics vcs https://git.example.edu/reporting/etsis-analytics.git
composer require 'your-org/etsis-analytics:1.0.0'
```

For a **public release**, push the reviewed tag to a public repository, submit the repository URL to Packagist, and configure publisher updates as documented by Packagist. Verify the published package, version, and source reference before testing installation. Use the same `composer require` command without adding the private VCS repository. [Composer library publishing](https://getcomposer.org/doc/02-libraries.md), [Composer repository types](https://getcomposer.org/doc/05-repositories.md), [Packagist publishing](https://packagist.org/about).

For either release channel, keep access tokens in deployment secrets rather than repository URLs or tracked files. Reviewer and installer should inspect the package source, transitive dependencies, lock changes, Composer plugin allowlist, and any build script or published asset. Use `composer audit` on the resolved project to check for known dependency advisories. It is not a substitute for reviewing module code.

## Deploy an install or upgrade

1. **Review and pin.** Resolve the package in staging and review `composer.json` and `composer.lock` changes for the etSIS deployment. Install from the approved lock in the release build, for example with `composer install --no-dev --optimize-autoloader`. Don't re-resolve libraries on the live server.
2. **Register without enabling.** Add the entry point to `packages` in `config/modules.php`. For an upgrade that cannot safely run against the old schema, keep the new release out of service until schema changes are complete. Run `php codex sis:modules --json` to inspect the proposed catalog before activation.
3. **Apply schema changes if needed.** Module migrations are visible to the regular runner even when the module is disabled. Review and back up before running `php codex migrate`. Use portable PDO operations and globally unique timestamp prefixes and class names shared with core and other modules. PhpMig resolves the global migration class from the filename. Preserve existing facts and verify the result before activating the module.
4. **Publish assets and grant duties.** Copy only the reviewed static files into `public/assets/modules/{id}/` as described by the release. Grant the module's documented duties through normal role administration. Web-server asset delivery is separate from module route permissions, so public assets must never contain private data.
5. **Enable and verify.** Add the ID and any explicitly required dependencies to the existing comma-separated `SIS_ENABLED_MODULES` value. Reload the web and long-running CLI processes with the new configuration. Validate the enabled catalog, open the page with a properly scoped test account, and confirm a user without the required scope cannot retrieve the results. Check any separately configured scheduled jobs or workers.

## Disable, roll back or retire

**Disable** by removing the module ID from enablement, disabling consumers first, and refreshing the processes. Stop separately configured jobs too. Confirm its protected routes and links are no longer registered. Files in the public document root remain accessible until the deployment removes them. Disablement preserves module data and migration receipts.

**Roll back code** only if the earlier release supports the schema and data format now in use. A Composer downgrade neither reverses migrations nor restores deleted data. If a migration cannot be safely reversed without losing recorded facts, prefer a tested forward fix or an authorized recovery plan that accounts for changes made after the backup.

**Retire** only after deciding what happens to data, migrations, and any exported reports. Keep the package available while its migration files are needed for rollback or audit. Remove static artifacts and revoke credentials deliberately. Do not add an automatic purge to an enablement toggle or Composer uninstall.

See the [operator module reference](../modules.md) for host-level details.
