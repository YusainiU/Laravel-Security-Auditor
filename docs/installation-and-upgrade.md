# Installation and upgrade

The v0.3.0 candidate is unreleased. For the currently documented public release use ^0.2.0; do not request ^0.3.0 until a tag exists. Run from the host Laravel root, not the package checkout. Back up application and database first.

```bash
composer config repositories.security-auditor vcs https://github.com/YusainiU/Laravel-Security-Auditor.git
composer require simplydigital/laravel-security-auditor:^0.2.0
composer show simplydigital/laravel-security-auditor
php artisan list security
php artisan vendor:publish --tag=security-auditor-config
php artisan migrate:status
php artisan migrate
php artisan config:clear
php artisan security:audit --composer
```

Stop on installation or migration errors; audit exit 1 means findings, 2 incomplete. Review pending migrations before applying. Do not duplicate migrations or regenerate an existing APP_KEY. See README for detailed account permissions and discovery troubleshooting. Candidate-only commands may not exist in older tags.

## Upgrade
Prepare the upgrade in development. Stop idle remediation workers after active operations finish; never interrupt mutation merely to upgrade. Resolve pending recovery first. Back up, inspect the desired release tag and update the host constraint if moving between minor versions (0.2 and 0.3 are distinct constraints). Preview the Composer update, review lock changes, then apply in development. Compare published config with vendor defaults and merge manually. Review migrations, test, check platform requirements and run audits. Deploy the tested lock file with composer install --no-dev --optimize-autoloader, reviewed migrations and normal deployment controls. Restart appropriate host workers. Production auditing only; do not start a remediation worker on production.

See [environment](environment.md), [web dashboard](web-dashboard.md), [CLI reference](cli-reference.md) and [compatibility](compatibility.md).
