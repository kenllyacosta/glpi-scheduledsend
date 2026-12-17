# ScheduledSend branding

The message and clock mark uses an ASOTECH blue-petrol background, white message and amber clock. The root `logo.png` (128×128 transparent PNG) is the file consumed by GLPI 12.0.3's installed-plugin cards, which detect the plugin-local PNG in `src/Glpi/Marketplace/View.php`. The Marketplace catalog uses the 40×40 version. No PHP, schema, settings or scheduling changes are required for this asset.

| Asset | Size / purpose |
|---|---|
| `logo.png` | 128×128, installed plugin card and README |
| `catalog/scheduledsend.png` | 40×40, catalog |
| `catalog/scheduledsend-64.png` | 64×64 |
| `catalog/scheduledsend-256.png` | 256×256 |
| `catalog/scheduledsend.svg` | Source vector |

The released v1.1.0 tag and its assets are immutable. For an existing manual installation, copy **only** the verified PNG to `/var/www/glpi/plugins/scheduledsend/logo.png` (adapt to the actual location); use a reviewed commit-pinned URL and SHA-256. Set owner root:www-data and mode 0644. Refresh the plugin list and verify the logo; no service or plugin restart or migration is needed. This extra visual asset is a local customization of the v1.1.0 runtime and does not alter its original manifest. Remove only that added file to revert (or restore the previous PNG if one existed).

For the 1.1.1 candidate and future releases, the packaging validator requires the PNG and includes it in the runtime manifest and both installable archives. When exporting an exact source tag with git archive, also include logo.png. The other sizes and SVG are repository/catalog assets, not installed files.

GLPI reference: https://github.com/glpi-project/glpi/blob/12.0.3/src/Glpi/Marketplace/View.php
