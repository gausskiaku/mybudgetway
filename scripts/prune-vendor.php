<?php

/*
 | Production build only (GitHub Actions): removes from vendor/ the files the
 | site never loads. Each file counts in the quota of a shared hosting account.
 | Run it before "composer dump-autoload", so the class map only lists what stays.
 |
 |   php scripts/prune-vendor.php path/to/vendor
 |
 | Licence files always stay: the licences of the packages require it.
 */

$vendor = rtrim(str_replace('\\', '/', $argv[1] ?? ''), '/');
if (! is_file("$vendor/composer/installed.json")) {
    fwrite(STDERR, "Not a vendor folder: $vendor\n");
    exit(1);
}

/** Why a file (path from vendor/) is useless on the server; null: it stays. */
function useless(string $path): ?string
{
    $parts = explode('/', $path);
    $name = end($parts);
    if (count($parts) < 4 && $parts[0] === 'composer' || preg_match('/^(licen[cs]e|copying|notice|copyright)/i', $name)) {
        return null;
    }
    // The app speaks French and English; Carbon falls back to English.
    if (str_starts_with($path, 'nesbot/carbon/src/Carbon/Lang/')) {
        return preg_match('/^(en|fr)(_\w+)?\.php$/', $name) ? null : 'date languages';
    }
    // Folders at the root of a package only: src/Test, for example, is real code.
    if (count($parts) > 3 && in_array($parts[2], ['tests', 'test', 'docs', 'doc', 'examples', '.github'], true)) {
        return 'tests and docs of the packages';
    }
    if (preg_match('/\.(md|rst)$/i', $name)) {
        return 'tests and docs of the packages';
    }
    if (count($parts) === 3 && preg_match('/^(composer\.json|package(-lock)?\.json|\.editorconfig|\.git(ignore|attributes)|.+\.(dist|neon|ya?ml))$/', $name)) {
        return 'development settings of the packages';
    }

    return null;
}

$removed = [];
$items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($vendor, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($items as $item) {
    if ($item->isDir() && ! $item->isLink()) {
        @rmdir($item->getPathname()); // only when empty

        continue;
    }
    $why = useless(substr(str_replace('\\', '/', $item->getPathname()), strlen($vendor) + 1));
    if ($why !== null && unlink($item->getPathname())) {
        $removed[$why] = ($removed[$why] ?? 0) + 1;
    }
}
foreach ($removed as $why => $count) {
    echo "$why: $count\n";
}
echo 'total: '.array_sum($removed)."\n";
