#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
workspace="$(mktemp -d)"
trap 'rm -rf -- "$workspace"' EXIT

# Pest installs its mutation stream wrapper after Composer's eager file
# loading. Use a disposable project so the public function file is instead
# loaded by PHPUnit's bootstrap, after the mutation wrapper is active.
cp -a "$root"/composer.json "$root"/phpunit.xml "$root"/src "$root"/tests "$root"/tools "$root"/vendor "$workspace/"
if [[ -f "$root/composer.lock" ]]; then
    cp "$root/composer.lock" "$workspace/"
fi

cd "$workspace"
php -r '$path = "composer.json"; $data = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR); unset($data["autoload"]["files"]); file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);'
composer dump-autoload --no-interaction --no-scripts

php vendor/bin/pest --mutate --everything --parallel --no-cache --bootstrap tools/mutation-bootstrap.php "$@"
