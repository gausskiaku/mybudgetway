<?php

/*
 | Automatic deployment (GitHub Actions > HostPapa), step before /api/deploy.
 |
 | Thousands of small files in vendor/ are too slow for FTP on shared hosting
 | (the server closes the connection), so GitHub uploads vendor as one zip:
 | deploy/vendor.zip. This script, which runs WITHOUT Laravel (vendor may be
 | missing or incomplete), unpacks it into vendor/ when it changed.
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
if (is_file(ROOT.'/vendor/autoload.php') && deploy_vendor_matches(ROOT.'/composer.lock', ROOT.'/vendor/composer/installed.json')) {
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
