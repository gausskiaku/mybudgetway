<?php

/*
 | Automatic deployment (GitHub Actions > HostPapa), step before /api/deploy.
 |
 | Thousands of small files in vendor/ are too slow for FTP on shared hosting
 | (the server closes the connection), so GitHub uploads vendor as one zip:
 | deploy/vendor.zip. This script, which runs WITHOUT Laravel (vendor may be
 | missing or incomplete), unpacks it into vendor/ when it changed.
 |
 | When a working vendor/ is already there, only the packages that changed are
 | unpacked: a second full copy (about 10 000 files) does not fit in the quota
 | of the shared hosting account ("Disk quota exceeded"). Files of vendor/ that
 | are not in the zip (see scripts/prune-vendor.php) are deleted at the end.
 |
 | Only answers a POST whose X-Deploy-Token header matches the SHA-256 written
 | by GitHub in deploy/token.sha256 (never in git, not reachable from the web).
 | Anything else gets a plain 404.
 */

const ROOT = __DIR__.'/..';

function deploy_vendor_answer(int $status, array $log): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => $status === 200, 'log' => $log], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function deploy_vendor_remove(string $dir): void
{
    if (! is_dir($dir) || is_link($dir)) {
        @unlink($dir);

        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() && ! $item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($dir);
}

/**
 * Are the packages of composer.lock the ones already in vendor/, and only them
 * (no dev tools, no leftover package)? Then there is nothing to unpack: classes
 * of the app itself are found without the zip.
 */
function deploy_vendor_matches(string $lockPath, string $installedPath): bool
{
    $lock = json_decode((string) @file_get_contents($lockPath), true);
    $installed = json_decode((string) @file_get_contents($installedPath), true);
    if (! is_array($lock['packages'] ?? null) || ! is_array($installed['packages'] ?? null) || $lock['packages'] === []) {
        return false;
    }
    // A vendor/ uploaded by hand from a development copy also holds the dev
    // tools (phpunit, pest, faker...): thousands of useless files on the host.
    // Then the zip, built with --no-dev, replaces it.
    if (($installed['dev'] ?? false) === true || ($installed['dev-package-names'] ?? []) !== []
        || count($installed['packages']) !== count($lock['packages'])) {
        return false;
    }
    $have = [];
    foreach ($installed['packages'] as $p) {
        $have[$p['name'] ?? ''] = ($p['version'] ?? '').'|'.($p['dist']['reference'] ?? '');
    }
    foreach ($lock['packages'] as $p) {
        if (($have[$p['name'] ?? ''] ?? null) !== ($p['version'] ?? '').'|'.($p['dist']['reference'] ?? '')) {
            return false;
        }
    }

    return true;
}

/**
 * @return array<string, string>|null package name => version|reference, null when unreadable
 */
function deploy_vendor_packages(string $json): ?array
{
    $data = json_decode($json, true);
    if (! is_array($data['packages'] ?? null) || $data['packages'] === []) {
        return null;
    }
    $list = [];
    foreach ($data['packages'] as $p) {
        $name = (string) ($p['name'] ?? '');
        if (! preg_match('#^[a-z0-9_.-]+/[a-z0-9_.-]+$#i', $name) || str_contains($name, '..')) {
            return null;
        }
        $list[$name] = ($p['version'] ?? '').'|'.($p['dist']['reference'] ?? '');
    }

    return $list;
}

/**
 * Compares vendor/ with the zip, by file names only.
 *
 * @return array{0: list<string>, 1: list<string>}|null files the zip has and vendor/ lacks, then the opposite
 */
function deploy_vendor_differences(ZipArchive $zip, string $vendor): ?array
{
    $want = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = (string) $zip->getNameIndex($i);
        if (! str_starts_with($entry, 'vendor/')) {
            return null;
        }
        if (! str_ends_with($entry, '/')) {
            $want[substr($entry, 7)] = true;
        }
    }
    if (! isset($want['autoload.php'], $want['composer/installed.json'])) {
        return null;
    }
    $have = [];
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($vendor, FilesystemIterator::SKIP_DOTS));
    foreach ($items as $item) {
        $have[str_replace(DIRECTORY_SEPARATOR, '/', substr($item->getPathname(), strlen($vendor) + 1))] = true;
    }
    unset($have['.deploy-zip.sha256']);

    return [array_map('strval', array_keys(array_diff_key($want, $have))), array_map('strval', array_keys(array_diff_key($have, $want)))];
}

/** Deletes the files of vendor/ that are not in the zip, and every empty folder (they count in the quota too). */
function deploy_vendor_prune(ZipArchive $zip, string $vendor): int
{
    $count = 0;
    foreach (deploy_vendor_differences($zip, $vendor)[1] ?? [] as $path) {
        $count += @unlink("$vendor/$path") ? 1 : 0;
    }
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($vendor, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        if ($item->isDir() && ! $item->isLink()) {
            @rmdir($item->getPathname()); // refused by the system unless empty
        }
    }

    return $count;
}

/**
 * Unpacks only the packages that are new or changed, plus Composer's own files,
 * then puts them in place; everything is put back if one step fails.
 * Null: the vendor/ in place cannot be updated this way (missing or damaged).
 *
 * @return array{0: bool, 1: string}|null
 */
function deploy_vendor_update(ZipArchive $zip, string $vendor, string $new, string $old): ?array
{
    $have = is_file($vendor.'/autoload.php') ? deploy_vendor_packages((string) @file_get_contents($vendor.'/composer/installed.json')) : null;
    $want = deploy_vendor_packages((string) $zip->getFromName('vendor/composer/installed.json'));
    if ($have === null || $want === null) {
        return null;
    }
    $changed = [];
    foreach ($want as $name => $version) {
        if (($have[$name] ?? null) !== $version || ! is_dir("$vendor/$name")) {
            $changed[$name] = false; // true once a file of it is seen in the zip
        }
    }
    // Same version, but files of it are missing here: unpacked again.
    foreach (deploy_vendor_differences($zip, $vendor)[0] ?? [] as $path) {
        $name = implode('/', array_slice(explode('/', $path), 0, 2));
        if (isset($want[$name])) {
            $changed[$name] = false;
        }
    }

    $entries = [];
    $composer = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = (string) $zip->getNameIndex($i);
        if (str_ends_with($entry, '/')) {
            continue;
        }
        $parts = explode('/', $entry);
        if ($parts[0] !== 'vendor' || in_array('..', $parts, true)) {
            return null;
        }
        // vendor/autoload.php, vendor/bin/x and vendor/composer/x.php (but not vendor/composer/pcre/...).
        if (count($parts) === 2 || (count($parts) === 3 && in_array($parts[1], ['composer', 'bin'], true))) {
            $entries[] = $entry;
            $composer[] = substr($entry, 7);
        } elseif (count($parts) > 3 && isset($changed["$parts[1]/$parts[2]"])) {
            $entries[] = $entry;
            $changed["$parts[1]/$parts[2]"] = true;
        }
    }
    if (! in_array('autoload.php', $composer, true)) {
        return null;
    }

    if (! @mkdir($new, 0755, true) || ! $zip->extractTo($new, $entries)) {
        return [false, error_get_last()['message'] ?? 'raison inconnue'];
    }

    // Packages first, then Composer's files, installed.json last: if the script
    // is cut short, the next run still sees that the update is not finished.
    $composer = array_values(array_diff($composer, ['composer/installed.json']));
    $moves = [...array_keys(array_filter($changed)), ...$composer, 'composer/installed.json'];
    $done = [];
    foreach ($moves as $path) {
        $target = "$vendor/$path";
        $saved = null;
        $ok = true;
        foreach ([dirname($target), dirname("$old/$path")] as $dir) {
            $ok = $ok && (is_dir($dir) || @mkdir($dir, 0755, true));
        }
        if ($ok && file_exists($target)) {
            $saved = "$old/$path";
            $ok = @rename($target, $saved);
            $saved = $ok ? $saved : null;
        }
        if (! $ok || ! @rename("$new/vendor/$path", $target)) {
            $why = error_get_last()['message'] ?? 'raison inconnue';
            if ($saved !== null) {
                @rename($saved, $target);
            }
            foreach (array_reverse($done) as [$to, $from]) {
                deploy_vendor_remove($to);
                if ($from !== null) {
                    @rename($from, $to);
                }
            }

            return [false, $why];
        }
        $done[] = [$target, $saved];
    }

    // Packages that are no longer used: nothing loads them any more.
    $gone = array_keys(array_diff_key($have, $want));
    foreach ($gone as $name) {
        deploy_vendor_remove("$vendor/$name");
    }

    return [true, 'vendor : '.count(array_filter($changed)).' paquet(s) mis à jour, '.count($gone).' retiré(s) ('.count($entries).' fichiers)'];
}

$given = (string) ($_SERVER['HTTP_X_DEPLOY_TOKEN'] ?? '');
$expected = trim((string) @file_get_contents(ROOT.'/deploy/token.sha256'));
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || strlen($given) < 32 || strlen($expected) !== 64
    || ! hash_equals($expected, hash('sha256', $given))) {
    http_response_code(404);
    exit;
}

@set_time_limit(600);
@ignore_user_abort(true);

$zipPath = ROOT.'/deploy/vendor.zip';
$wanted = trim((string) @file_get_contents(ROOT.'/deploy/vendor.sha256'));
$markerPath = ROOT.'/vendor/.deploy-zip.sha256';
$current = trim((string) @file_get_contents($markerPath));

if ($wanted !== '' && $wanted === $current && is_file(ROOT.'/vendor/autoload.php')) {
    deploy_vendor_answer(200, ['vendor : déjà à jour']);
}
$same = is_file(ROOT.'/vendor/autoload.php') && deploy_vendor_matches(ROOT.'/composer.lock', ROOT.'/vendor/composer/installed.json');
if ($same && is_file($zipPath) && class_exists(ZipArchive::class) && $wanted !== '' && hash_equals($wanted, hash_file('sha256', $zipPath))) {
    // Same packages, but useless files are still here (or some are missing): not finished.
    $check = new ZipArchive;
    if ($check->open($zipPath) === true) {
        $same = in_array(deploy_vendor_differences($check, ROOT.'/vendor'), [null, [[], []]], true);
        $check->close();
    }
}
if ($same) {
    deploy_vendor_answer(200, ['vendor : mêmes paquets que composer.lock, rien à décompresser']);
}
if (! is_file($zipPath)) {
    deploy_vendor_answer(500, ['!! deploy/vendor.zip introuvable : l\'envoi FTP est-il allé jusqu\'au bout ?']);
}
if (! class_exists(ZipArchive::class)) {
    deploy_vendor_answer(500, ['!! Extension PHP « zip » absente : cPanel > Select PHP Version > Extensions > cochez zip.']);
}
if ($wanted !== '' && ! hash_equals($wanted, hash_file('sha256', $zipPath))) {
    deploy_vendor_answer(500, ['!! deploy/vendor.zip incomplet (empreinte différente) : relancez la mise en ligne.']);
}

$new = ROOT.'/vendor.new';
$old = ROOT.'/vendor.old';
deploy_vendor_remove($new);
deploy_vendor_remove($old);

$zip = new ZipArchive;
if ($zip->open($zipPath) !== true) {
    deploy_vendor_answer(500, ['!! deploy/vendor.zip illisible : relancez la mise en ligne.']);
}

$update = deploy_vendor_update($zip, ROOT.'/vendor', $new, $old);
if ($update !== null) {
    $pruned = $update[0] ? deploy_vendor_prune($zip, ROOT.'/vendor') : 0;
    $zip->close();
    deploy_vendor_remove($new);
    deploy_vendor_remove($old);
    if (! $update[0]) {
        deploy_vendor_answer(500, ['!! Mise à jour de vendor impossible (droits, espace disque ou nombre de fichiers), l\'ancien reste en place. '.str_replace(realpath(ROOT) ?: ROOT, '', $update[1])]);
    }
    @file_put_contents($markerPath, $wanted);
    // Laravel's list of packages may name one that is gone; it is rebuilt at the next request.
    @unlink(ROOT.'/bootstrap/cache/packages.php');
    @unlink(ROOT.'/bootstrap/cache/services.php');
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    deploy_vendor_answer(200, [$update[1], "vendor : $pruned fichier(s) inutile(s) supprimé(s)"]);
}

$count = $zip->numFiles;
if (! @mkdir($new, 0755, true) || ! $zip->extractTo($new)) {
    $zip->close();
    $why = (error_get_last()['message'] ?? 'raison inconnue').' ; espace libre : '.(function_exists('disk_free_space') ? (int) ((@disk_free_space(ROOT) ?: 0) / 1048576).' Mo' : 'inconnu');
    deploy_vendor_remove($new);
    deploy_vendor_answer(500, ['!! Décompression de vendor impossible (droits, espace disque ou nombre de fichiers). '.str_replace(realpath(ROOT) ?: ROOT, '', $why)]);
}
$zip->close();

// The zip holds the folder "vendor/".
$unpacked = is_dir($new.'/vendor') ? $new.'/vendor' : $new;
if (! is_file($unpacked.'/autoload.php')) {
    deploy_vendor_remove($new);
    deploy_vendor_answer(500, ['!! deploy/vendor.zip ne contient pas vendor/autoload.php.']);
}

// Swap: the site uses the old vendor until the very last moment.
if (is_dir(ROOT.'/vendor') && ! @rename(ROOT.'/vendor', $old)) {
    deploy_vendor_remove($new);
    deploy_vendor_answer(500, ['!! Impossible de remplacer l\'ancien dossier vendor.']);
}
if (! @rename($unpacked, ROOT.'/vendor')) {
    @rename($old, ROOT.'/vendor');
    deploy_vendor_remove($new);
    deploy_vendor_answer(500, ['!! Impossible de mettre le nouveau dossier vendor en place.']);
}
@file_put_contents($markerPath, $wanted);
deploy_vendor_remove($new);
deploy_vendor_remove($old);
if (function_exists('opcache_reset')) {
    @opcache_reset();
}

deploy_vendor_answer(200, ["vendor : décompressé ($count éléments)"]);
