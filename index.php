<?php
declare(strict_types=1);

// Root entry: go to the installer until config exists, then to the app.
// On shared hosting you may instead point the document root at public/.
if (!is_file(__DIR__ . '/config/config.local.php')) {
    header('Location: install/index.php');
} else {
    header('Location: public/index.php');
}
exit;
