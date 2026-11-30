# Laravel Security Auditor

A reusable Laravel package for security auditing of Composer and NPM dependencies and PHP runtime inspection.

**Development status:** Read-only audit foundation. Automated remediation, rollback, severity summaries and PHP CVE matching are planned, not yet available.

## Requirements

- PHP 8.3 or later, subject to the host Laravel framework's requirements
- Laravel 12 or 13
- Composer with support for `audit --locked --format=json`
- Node.js and npm for frontend auditing
- Internet access to configured advisory services
- A Composer lock file and, for NPM auditing, a package-lock.json

## Installation

The package is not yet published on Packagist. Install the development branch using either method below in a **separate Laravel application**, not inside the security auditor package itself.

### Option A: Install from GitHub

From the root of your Laravel application (the directory containing artisan):

```bash
composer config repositories.security-auditor vcs https://github.com/YusainiU/Laravel-Security-Auditor.git
composer require simplydigital/laravel-security-auditor:dev-feature/security-audit-foundation --dev
```

The repository is currently private; GitHub authentication may be required. Do not commit credentials.

### Option B: Install from a local checkout (recommended for package development)

Clone the package alongside your Laravel application:

```bash
git clone -b feature/security-audit-foundation https://github.com/YusainiU/Laravel-Security-Auditor.git
```

Example directory layout:

```text
Development/
├── Laravel-Security-Auditor/
└── Legal-Desk-Assistance/
```

From your Laravel application directory:

```bash
cd Legal-Desk-Assistance
composer config repositories.security-auditor path ../Laravel-Security-Auditor
composer require simplydigital/laravel-security-auditor:dev-feature/security-audit-foundation --dev
```

Composer normally symlinks a local path repository when supported. Check the installation output; if mirrored instead, reinstall or update the dependency after editing the package. Keep local path repository configuration out of shared or production deployments unless that path is available there.

## Running the package

Laravel auto-discovery registers the Artisan command. Verify it from the application root:

```bash
php artisan list security
```

| Command | Purpose |
| --- | --- |
| `php artisan security:audit` | Run all scanners |
| `php artisan security:audit --composer` | Audit locked PHP and Laravel dependencies |
| `php artisan security:audit --npm` | Audit frontend dependencies |
| `php artisan security:audit --php` | Inspect PHP CLI version |
| `php artisan security:audit --composer --npm` | Run both dependency scanners |
| `php artisan security:audit --help` | Show command options |

Example:

```bash
php artisan security:audit --composer
echo $?
```

### Exit codes

| Code | Meaning |
| --- | --- |
| 0 | Selected audits passed or are not applicable |
| 1 | Dependency issues detected |
| 2 | Audit incomplete or failed |

An incomplete audit takes precedence over findings. The PHP scanner currently reports the CLI version only and returns code 2 because it cannot verify runtime CVEs. Consequently the default full audit currently returns 2. PHP-FPM and Apache runtime versions may differ from CLI PHP.

## Updating

From the Laravel application root, for a GitHub installation:

```bash
composer update simplydigital/laravel-security-auditor
```

For a symlinked local checkout, pull the latest changes in the package repository; run Composer update in the application if package metadata or dependencies change.

## Uninstalling

From the Laravel application root:

```bash
composer remove simplydigital/laravel-security-auditor --dev
composer config --unset repositories.security-auditor
```

## Package development

From the security auditor repository itself:

```bash
composer validate --strict
composer install
find src -name '*.php' -exec php -l {} \;
```

Do not run composer require for this package inside its own directory. Composer will report that the root package cannot require itself. Install it in a separate Laravel application to exercise Artisan commands.

## Troubleshooting

- **Root package cannot require itself:** change to the Laravel application's directory.
- **Package not found:** check the configured repository, branch name, authentication and local path.
- **Command not found:** run `composer dump-autoload` and `php artisan package:discover` in the application.
- **Audit incomplete:** verify Composer/npm availability, lock files and network access. PHP runtime verification is not implemented yet.
- **Dependency conflict:** inspect Composer's error and use `composer why-not` with the desired package version. Do not bypass platform or security requirements.

## Security and limitations

Audits retrieve current advisories through Composer and npm. They are read-only with respect to project dependencies; npm may write its own cache/logs and sends dependency metadata to its configured registry. Composer plugins and scripts are disabled during auditing, which may affect private repositories that depend on plugins.

A passing dependency audit does not prove that the application or operating system is secure. Check PHP and OS vendor advisories separately. No dependency updates, system upgrades or database migrations are performed by this version.

See [foundation documentation](docs/foundation.md) for additional details.

## Licence

GPL-3.0-or-later.
