# Testing
Run the following from a clean checkout in an isolated development environment with PHP 8.3 and Composer:
```bash
sha256sum -c RUNTIME-SHA256SUMS
find src tests -name '*.php' -type f -print0 | xargs -0 -n1 php -l
php -l setup.php
php -l hook.php
composer validate --no-check-publish
composer install --no-interaction --prefer-dist
composer qa
composer audit
composer style
```
The separate GitHub Actions quality job obtains the exact GLPI 12.0.3 sources for PHPStan. The package job is gated on checks and quality. No remote CI run, dependency-lock review or measured coverage is claimed. Isolated tests do not replace native integration. Use a synthetic isolated GLPI 12.0.3 clone, local mail capture, fresh snapshots and native HTTP authorization contexts. Do not inject faults in production. See QA-SUMMARY.md for observed results and open gates.
