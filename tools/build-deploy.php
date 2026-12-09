<?php
/**
 * Builds an upload-ready copy of the site for shared or free PHP hosting.
 *
 *   C:/xampp/php/php.exe tools/build-deploy.php [options]
 *
 * Options:
 *   --base-url=PATH   URL path the site is served from: "" for the domain root (default), "/hotel" for a sub-folder
 *   --db-host=HOST    \
 *   --db-port=PORT     |  when --db-host, --db-name and --db-user are given,
 *   --db-name=NAME     |  config/config.local.php is written into the build
 *   --db-user=USER     |  (otherwise copy config.local.example.php and fill it in on the server)
 *   --db-pass=PASS    /
 *   --demo=1|0        show the demo sign-in accounts (default 1)
 *
 * Output (in build/, which is not committed):
 *   build/upload/                  the files to upload into your hosting's web root (htdocs / public_html)
 *   build/aurelia-grand-upload.zip the same files as one zip, for hosts whose file manager can extract archives
 *   build/schema.sql               import this into your database with phpMyAdmin
 *
 * Tests, tools, docs, Node files and the CSS sources are left out on purpose.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$opts = getopt('', ['base-url::', 'db-host::', 'db-port::', 'db-name::', 'db-user::', 'db-pass::', 'demo::']);

$baseUrl = rtrim((string) ($opts['base-url'] ?? ''), '/');
if ($baseUrl !== '' && !preg_match('#^/[A-Za-z0-9._~\-/]+$#', $baseUrl)) {
    fwrite(STDERR, "--base-url must be empty or a path such as /hotel\n");
    exit(1);
}

$build = $root . '/build';
$upload = $build . '/upload';

// ---------------------------------------------------------------------------
// What gets uploaded
// ---------------------------------------------------------------------------
$include = [
    '.htaccess', '404.php', 'index.php', 'rooms.php', 'book.php', 'booking-confirmation.php', 'my-bookings.php',
    'login.php', 'register.php', 'logout.php', 'forgot-password.php', 'reset-password.php',
    'actions', 'admin', 'config', 'includes', 'lib',
    'assets/css/compiled.css', 'assets/js', 'assets/images',
    'assets/uploads/.htaccess', 'assets/uploads/rooms/.gitkeep',
    'storage/.htaccess', 'storage/logs/.gitkeep', 'storage/sessions/.gitkeep',
];
$exclude = [
    'config/config.local.php',   // never ship the developer's local overrides
];

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------
function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    @rmdir($dir);   // may be locked (e.g. a shell is inside it); its contents are already gone
}

function copy_into(string $src, string $dest): int
{
    if (is_file($src)) {
        if (!is_dir(dirname($dest))) {
            mkdir(dirname($dest), 0755, true);
        }
        copy($src, $dest);
        return 1;
    }
    $count = 0;
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($items as $item) {
        $target = $dest . substr($item->getPathname(), strlen($src));
        if ($item->isDir()) {
            if (!is_dir($target)) {
                mkdir($target, 0755, true);
            }
        } else {
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0755, true);
            }
            copy($item->getPathname(), $target);
            $count++;
        }
    }
    return $count;
}

// ---------------------------------------------------------------------------
// Build
// ---------------------------------------------------------------------------
// Only ever delete the generated output folders inside this project's build/.
rrmdir($upload);
@unlink($build . '/aurelia-grand-upload.zip');
@unlink($build . '/schema.sql');
if (!is_dir($build)) {
    mkdir($build, 0755, true);
}

$files = 0;
foreach ($include as $path) {
    $src = $root . '/' . $path;
    if (!file_exists($src)) {
        fwrite(STDERR, "Missing: {$path}\n");
        exit(1);
    }
    $files += copy_into($src, $upload . '/' . $path);
}
foreach ($exclude as $path) {
    if (is_file($upload . '/' . $path)) {
        unlink($upload . '/' . $path);
        $files--;
    }
}

// ErrorDocument paths are absolute from the web root.
$htaccess = (string) file_get_contents($upload . '/.htaccess');
$htaccess = preg_replace('#^ErrorDocument (403|404) \S+$#m', 'ErrorDocument $1 ' . $baseUrl . '/404.php', $htaccess, -1, $n);
if ($n !== 2) {
    fwrite(STDERR, "Could not rewrite the ErrorDocument lines in .htaccess\n");
    exit(1);
}
file_put_contents($upload . '/.htaccess', $htaccess);

// Optional server config.
$wroteConfig = false;
if (!empty($opts['db-host']) && !empty($opts['db-name']) && !empty($opts['db-user'])) {
    $local = [
        'app' => [
            'env'      => 'production',
            'base_url' => $baseUrl,
            'demo'     => !isset($opts['demo']) || filter_var($opts['demo'], FILTER_VALIDATE_BOOLEAN),
            'timezone' => 'Asia/Dhaka',
        ],
        'db' => [
            'host' => (string) $opts['db-host'],
            'port' => (int) ($opts['db-port'] ?? 3306),
            'name' => (string) $opts['db-name'],
            'user' => (string) $opts['db-user'],
            'pass' => (string) ($opts['db-pass'] ?? ''),
        ],
    ];
    file_put_contents(
        $upload . '/config/config.local.php',
        "<?php\n// Generated by tools/build-deploy.php on " . date('Y-m-d H:i') . ". Keep this file private.\nreturn " . var_export($local, true) . ";\n"
    );
    $files++;
    $wroteConfig = true;
}

copy($root . '/database/schema.sql', $build . '/schema.sql');

// Zip (ZipArchive when available, otherwise the tar that ships with Windows 10+ / macOS / Linux).
$zip = $build . '/aurelia-grand-upload.zip';
$zipped = false;
if (class_exists('ZipArchive')) {
    $za = new ZipArchive();
    if ($za->open($zip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($upload, FilesystemIterator::SKIP_DOTS));
        foreach ($items as $item) {
            $za->addFile($item->getPathname(), str_replace('\\', '/', substr($item->getPathname(), strlen($upload) + 1)));
        }
        $zipped = $za->close();
    }
}
if (!$zipped && function_exists('exec')) {
    // Windows' own bsdtar writes zips with -a (GNU tar from Git for Windows cannot, so name it explicitly).
    $winTar = (string) getenv('SystemRoot') . '\\System32\\tar.exe';
    if (PHP_OS_FAMILY === 'Windows' && is_file($winTar)) {
        exec(escapeshellarg($winTar) . ' -a -c -f ' . escapeshellarg($zip) . ' -C ' . escapeshellarg($upload) . ' . 2>&1', $out, $code);
    } else {
        exec('cd ' . escapeshellarg($upload) . ' && zip -qr ' . escapeshellarg($zip) . ' . 2>&1', $out, $code);
    }
    $zipped = $code === 0 && is_file($zip);
}

echo "Build ready\n";
echo "  Files to upload : build/upload/ ({$files} files)\n";
echo '  Zip of the same : ' . ($zipped ? 'build/aurelia-grand-upload.zip (' . round(filesize($zip) / 1048576, 1) . " MB)\n" : "not created (no zip tool found); upload build/upload/ instead\n");
echo "  Database import : build/schema.sql\n";
echo '  Base URL        : ' . ($baseUrl === '' ? '/ (domain root)' : $baseUrl) . "\n";
echo '  Server config   : ' . ($wroteConfig
    ? "config/config.local.php written (production mode)\n"
    : "not written. On the server, copy config/config.local.example.php to config/config.local.php and fill it in\n");
