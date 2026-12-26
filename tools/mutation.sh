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

if [[ "${COMPONENTA_STRING_ENFORCE_STRICT_SCORE:-}" == 1 ]]; then
    export COMPONENTA_STRING_MUTATION_RECEIPT="$workspace/strict-mutation.json"
fi

php vendor/bin/pest --mutate --everything --parallel --no-cache --bootstrap tools/mutation-bootstrap.php "$@"

if [[ "${COMPONENTA_STRING_ENFORCE_STRICT_SCORE:-}" == 1 ]]; then
    php -r '
        $receipt = $argv[1];
        $counts = is_file($receipt) ? json_decode(file_get_contents($receipt), true, flags: JSON_THROW_ON_ERROR) : null;
        if ($counts === null || $counts["total"] === 0 || $counts["pending"] !== 0
            || 100 * $counts["tested"] < 90 * $counts["total"]
        ) {
            fwrite(STDERR, "A complete strict mutation score of at least 90% is required.\n");
            exit(1);
        }
    ' "$COMPONENTA_STRING_MUTATION_RECEIPT"
fi
