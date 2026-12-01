<?php
/**
 * Attasa Book — démarrage automatique.
 *
 * Fait tout ce qui est nécessaire pour que le site s'ouvre dans le navigateur :
 * extensions PHP, démarrage de MySQL (XAMPP), création de la base, installation
 * des dépendances, migrations, données de démonstration, lien de stockage,
 * puis lancement du serveur et ouverture du navigateur.
 *
 * Lancé par DEMARRER-ATTASSA.bat (Windows) ; fonctionne aussi sous Linux/macOS.
 * Relançable autant de fois que voulu : il ne refait que ce qui manque.
 *
 * Options : --no-serve (tout préparer sans lancer le serveur)
 *           --port=8000
 */

$root = dirname(__DIR__);
chdir($root);

$isWindows = PHP_OS_FAMILY === 'Windows';
$noServe   = in_array('--no-serve', $argv, true);
$port      = 8000;
foreach ($argv as $a) {
    if (preg_match('/^--port=(\d+)$/', $a, $m)) $port = (int) $m[1];
}

function titre(string $t): void { echo "\n=== $t ".str_repeat('=', max(0, 56 - strlen($t)))."\n"; }
function ok(string $t): void    { echo "  [OK] $t\n"; }
function info(string $t): void  { echo "  $t\n"; }
function stop(string $t, string $aide = ""): void
{
    echo "\n  /!\\ $t\n";
    if ($aide !== '') echo "      $aide\n";
    echo "\n  Demarrage interrompu.\n";
    exit(1);
}

/** Exécute une commande en affichant sa sortie ; renvoie le code de retour. */
function run(string $cmd): int
{
    $code = 0;
    passthru($cmd, $code);
    return $code;
}

/** Lit les variables du fichier .env. */
function envVars(string $file): array
{
    $vars = [];
    foreach (@file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*"?([^"#]*?)"?\s*$/', $line, $m)) $vars[$m[1]] = $m[2];
    }
    return $vars;
}

echo "\n";
echo "  ===========================================================\n";
echo "   ATTASA BOOK - demarrage automatique\n";
echo "  ===========================================================\n";

// ─── 0. Mise a jour automatique depuis GitHub ────────────────────────────────
// Permet de recevoir les corrections sans aucune commande a taper.
// Desactivable avec --no-update. Sans reseau ou en cas de modification locale,
// la mise a jour est simplement ignoree.
if (!in_array('--no-update', $argv, true) && !getenv('ATTASA_UPDATED') && is_dir('.git')) {
    $sondeGit = $isWindows ? 'where git 2>nul' : 'command -v git 2>/dev/null';
    if (trim((string) @shell_exec($sondeGit)) !== '') {
        $avant = trim((string) @shell_exec('git rev-parse HEAD 2>&1'));
        @shell_exec('git pull --ff-only --quiet 2>&1');
        $apres = trim((string) @shell_exec('git rev-parse HEAD 2>&1'));
        if ($avant !== '' && $apres !== '' && $avant !== $apres) {
            echo "\n  Mise a jour recuperee depuis GitHub. Relancement...\n";
            putenv('ATTASA_UPDATED=1');
            $relance = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '
                     . implode(' ', array_map('escapeshellarg', array_slice($argv, 1)));
            exit(run($relance));
        }
    }
}

// ─── 1. Version de PHP ───────────────────────────────────────────────────────
titre('1/10 PHP');
if (version_compare(PHP_VERSION, '8.2.0', '<')) {
    stop('PHP '.PHP_VERSION.' est trop ancien (Laravel 11 exige 8.2 minimum).',
         'Installez une version recente de XAMPP : https://www.apachefriends.org/fr/download.html');
}
ok('PHP '.PHP_VERSION);

// ─── 2. Extensions PHP (activation automatique dans php.ini) ─────────────────
titre('2/10 Extensions PHP');
$requises = ['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'zip', 'gd', 'curl', 'tokenizer', 'xml'];
$manquantes = array_values(array_filter($requises, fn ($e) => !extension_loaded($e)));

if ($manquantes) {
    $ini = php_ini_loaded_file();
    info('Manquantes : '.implode(', ', $manquantes));

    if ($ini && is_writable($ini) && !getenv('ATTASA_INI_PATCHED')) {
        copy($ini, $ini.'.attasa-backup');
        $contenu = file_get_contents($ini);
        $modifie = $contenu;
        foreach ($manquantes as $ext) {
            // Décommente « ;extension=zip » ou « ;extension=php_zip.dll »
            $modifie = preg_replace(
                '/^\s*;\s*(extension\s*=\s*(?:php_)?'.preg_quote($ext, '/').'(?:\.dll)?\s*)$/mi',
                '$1',
                $modifie
            );
        }
        if ($modifie !== $contenu) {
            file_put_contents($ini, $modifie);
            info('php.ini mis a jour (sauvegarde : '.basename($ini).'.attasa-backup)');
            info('Rechargement de PHP avec les nouvelles extensions...');
            // Les extensions ne se chargent qu'au démarrage : on relance ce script.
            putenv('ATTASA_INI_PATCHED=1');
            $cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '
                 . implode(' ', array_map('escapeshellarg', array_slice($argv, 1)));
            exit(run($cmd));
        }
    }

    $encore = array_values(array_filter($requises, fn ($e) => !extension_loaded($e)));
    if ($encore) {
        stop('Extensions PHP absentes : '.implode(', ', $encore),
             'Ouvrez '.($ini ?: 'php.ini').' et retirez le point-virgule devant les lignes extension=... correspondantes.');
    }
}
ok('toutes les extensions requises sont chargees');

// ─── 3. Fichier .env ─────────────────────────────────────────────────────────
titre('3/10 Configuration (.env)');
if (!file_exists('.env')) {
    if (!file_exists('.env.xampp')) stop('.env.xampp introuvable : archive incomplete.');
    copy('.env.xampp', '.env');
    ok('.env cree a partir de .env.xampp');
} else {
    ok('.env deja present');
}
$env  = envVars('.env');
$dbh  = $env['DB_HOST']     ?? '127.0.0.1';
$dbp  = $env['DB_PORT']     ?? '3306';
$dbn  = $env['DB_DATABASE'] ?? 'attasabook';
$dbu  = $env['DB_USERNAME'] ?? 'root';
$dbpw = $env['DB_PASSWORD'] ?? '';

// ─── 4. MySQL (demarrage automatique sous XAMPP) ─────────────────────────────
titre('4/10 MySQL');
$connexion = function () use ($dbh, $dbp, $dbu, $dbpw): ?PDO {
    try {
        return new PDO("mysql:host=$dbh;port=$dbp", $dbu, $dbpw, [PDO::ATTR_TIMEOUT => 3]);
    } catch (Throwable $e) {
        return null;
    }
};

$pdo = $connexion();

if (!$pdo && $isWindows) {
    $candidats = [];
    foreach (['C:', 'D:', 'E:'] as $lettre) $candidats[] = "$lettre\\xampp\\mysql\\bin\\mysqld.exe";
    $mysqld = null;
    foreach ($candidats as $c) if (file_exists($c)) { $mysqld = $c; break; }

    if ($mysqld) {
        $iniMy = dirname($mysqld).'\\my.ini';
        info('MySQL arrete : demarrage de '.$mysqld.'...');
        $args = file_exists($iniMy) ? ' --defaults-file="'.$iniMy.'"' : '';
        // Démarrage détaché : la fenêtre du serveur MySQL reste ouverte en arrière-plan.
        pclose(popen('start "MySQL (Attasa Book)" /MIN "'.$mysqld.'"'.$args.' --standalone', 'r'));
        for ($i = 0; $i < 30 && !$pdo; $i++) { sleep(1); $pdo = $connexion(); }
    }
}

if (!$pdo) {
    stop("MySQL ne repond pas sur $dbh:$dbp (utilisateur « $dbu »).",
         $isWindows
            ? 'Ouvrez le panneau XAMPP et cliquez sur Start a cote de MySQL, puis relancez.'
            : 'Demarrez le serveur MySQL, puis relancez.');
}
ok("MySQL repond sur $dbh:$dbp");

$pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbn` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
ok("base `$dbn` prete");

// ─── 5. Dependances PHP (Composer, telecharge si absent) ─────────────────────
titre('5/10 Dependances PHP');
if (!file_exists('vendor/autoload.php')) {
    $composer = null;
    $sonde = $isWindows ? 'where composer 2>nul' : 'command -v composer 2>/dev/null';
    $trouve = trim((string) @shell_exec($sonde));
    if ($trouve !== '') {
        $composer = 'composer';
    } elseif (file_exists('composer.phar')) {
        $composer = escapeshellarg(PHP_BINARY).' composer.phar';
    } else {
        info('Composer absent : telechargement de composer.phar...');
        $installeur = @file_get_contents('https://getcomposer.org/installer');
        if ($installeur === false) {
            stop('Impossible de telecharger Composer (pas de connexion Internet ?).',
                 'Installez-le manuellement : https://getcomposer.org/Composer-Setup.exe');
        }
        file_put_contents('composer-setup.php', $installeur);
        run(escapeshellarg(PHP_BINARY).' composer-setup.php --quiet');
        @unlink('composer-setup.php');
        if (!file_exists('composer.phar')) stop('Echec de l installation de Composer.');
        $composer = escapeshellarg(PHP_BINARY).' composer.phar';
        ok('composer.phar installe');
    }

    info('Installation des dependances (quelques minutes la premiere fois)...');
    // --no-dev : les outils de developpement (phpunit, pint) sont inutiles pour
    // faire tourner le site et representent l essentiel du telechargement.
    if (run($composer.' install --no-interaction --prefer-dist --no-dev --optimize-autoloader') !== 0 || !file_exists('vendor/autoload.php')) {
        stop('composer install a echoue.', 'Lisez le message ci-dessus : il indique la cause.');
    }
}
ok('dependances PHP installees');

// ─── 6. Cle applicative ──────────────────────────────────────────────────────
titre('6/10 Cle applicative');
$env = envVars('.env');
if (empty($env['APP_KEY'])) {
    run(escapeshellarg(PHP_BINARY).' artisan key:generate --force');
} else {
    ok('APP_KEY deja definie');
}

// ─── 7. Tables et donnees de demonstration ───────────────────────────────────
titre('7/10 Base de donnees');
run(escapeshellarg(PHP_BINARY).' artisan config:clear');
$aDesTables = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ".$pdo->quote($dbn)
)->fetchColumn();

if ($aDesTables === 0) {
    info('Base vide : creation des tables et des donnees de demonstration...');
    if (run(escapeshellarg(PHP_BINARY).' artisan migrate --seed --force') !== 0) {
        stop('La creation des tables a echoue.');
    }
} else {
    info("$aDesTables tables deja presentes : mise a jour uniquement.");
    run(escapeshellarg(PHP_BINARY).' artisan migrate --force');
}
ok('base de donnees prete');

// ─── 8. Lien de stockage et interface compilee ───────────────────────────────
titre('8/10 Fichiers');
if (!file_exists('public/storage')) {
    run(escapeshellarg(PHP_BINARY).' artisan storage:link');
    if (!file_exists('public/storage') && $isWindows) {
        // Windows refuse les liens symboliques sans droits admin : jonction a la place.
        info('Lien symbolique refuse par Windows : creation d une jonction...');
        pclose(popen('mklink /J "'.$root.'\\public\\storage" "'.$root.'\\storage\\app\\public"', 'r'));
        sleep(1);
    }
}
file_exists('public/storage')
    ? ok('lien de stockage en place')
    : info('[Attention] Lien de stockage absent : les images envoyees ne s afficheront pas.');

if (!file_exists('public/build/manifest.json')) {
    stop('Interface non compilee (public/build absent).',
         'Installez Node.js (https://nodejs.org) puis lancez : npm install && npm run build');
}
ok('interface compilee presente');

// ─── 9. Temps reel (Reverb), si active dans le .env ──────────────────────────
titre('9/10 Temps reel');
$env = envVars('.env');
if (($env['BROADCAST_CONNECTION'] ?? 'log') === 'reverb') {
    $portWs = (int) ($env['REVERB_SERVER_PORT'] ?? 8080);
    $hoteWs = $env['REVERB_SERVER_HOST'] ?? '127.0.0.1';
    $ouvert = @fsockopen($hoteWs === '0.0.0.0' ? '127.0.0.1' : $hoteWs, $portWs, $e1, $e2, 1);
    if ($ouvert) {
        fclose($ouvert);
        ok("serveur WebSocket deja en ecoute sur $hoteWs:$portWs");
    } else {
        info('Demarrage du serveur WebSocket (Reverb)...');
        $cmdWs = escapeshellarg(PHP_BINARY).' artisan reverb:start';
        if ($isWindows) {
            pclose(popen('start "Reverb (Attasa Book)" /MIN '.$cmdWs, 'r'));
        } else {
            pclose(popen($cmdWs.' > /dev/null 2>&1 &', 'r'));
        }
        for ($i = 0; $i < 10; $i++) {
            sleep(1);
            $ouvert = @fsockopen($hoteWs === '0.0.0.0' ? '127.0.0.1' : $hoteWs, $portWs, $e1, $e2, 1);
            if ($ouvert) { fclose($ouvert); break; }
        }
        if ($ouvert) {
            ok("serveur WebSocket demarre sur $hoteWs:$portWs");
        } else {
            info('[Attention] Le serveur WebSocket n a pas demarre.');
            info('            Remettez BROADCAST_CONNECTION=log dans .env si l envoi');
            info('            de messages renvoie une erreur.');
        }
    }
} else {
    info('Temps reel desactive (BROADCAST_CONNECTION=log). Le site fonctionne,');
    info('les nouveaux messages apparaissent au rafraichissement.');
}

// ─── 10. Serveur et navigateur ───────────────────────────────────────────────
titre('10/10 Serveur');
$url = "http://127.0.0.1:$port";

if ($noServe) {
    ok("preparation terminee (serveur non lance, --no-serve)");
    exit(0);
}

echo "\n";
echo "  ===========================================================\n";
echo "   Le site est accessible sur : $url\n";
echo "   Identifiants : admin@attasabook.com / Admin@2024!\n";
echo "\n";
echo "   NE FERMEZ PAS cette fenetre : la fermer arrete le site.\n";
echo "  ===========================================================\n\n";

// Ouverture du navigateur quelques secondes apres le demarrage du serveur.
if ($isWindows) {
    pclose(popen('start "" cmd /c "timeout /t 4 >nul & start \"\" '.$url.'"', 'r'));
} elseif (PHP_OS_FAMILY === 'Darwin') {
    pclose(popen('(sleep 4; open '.escapeshellarg($url).') >/dev/null 2>&1 &', 'r'));
} else {
    pclose(popen('(sleep 4; xdg-open '.escapeshellarg($url).') >/dev/null 2>&1 &', 'r'));
}

run(escapeshellarg(PHP_BINARY).' artisan serve --host=127.0.0.1 --port='.$port);
