<?php

$allowedAddresses = ['127.0.0.1', '::1', '::ffff:127.0.0.1'];
$remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remoteAddress, $allowedAddresses, true)) {
    http_response_code(403);
    exit('This connection check is available only from this computer.');
}

require_once __DIR__ . '/../includes/db.php';

try {
    $connection = db();
    $databaseName = $connection->query('SELECT DATABASE()')->fetchColumn();
    $message = 'Connection successful';
    $detail = 'Connected to ' . (string) $databaseName . '.';
    $state = 'success';
    http_response_code(200);
} catch (PDOException $exception) {
    $message = 'Connection failed';
    $detail = 'Check that MySQL is running and the settings in config/database.php are correct.';
    $state = 'failure';
    http_response_code(503);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Database connection check</title>
    <style>
        body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f5f4f0;color:#202839;font:16px/1.5 'Segoe UI',Arial,sans-serif}
        main{width:min(440px,calc(100% - 40px));padding:30px;background:#fff;border:1px solid #e4e2dc;border-radius:12px}
        h1{margin:0 0 8px;font-size:22px}.success{color:#286143}.failure{color:#a33a35}p{margin:0 0 20px;color:#747b87}
        a{color:#34425c;font-weight:600}
    </style>
</head>
<body>
    <main>
        <h1 class="<?= htmlspecialchars($state, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></h1>
        <p><?= htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') ?></p>
        <a href="../">Return to Hotel Desk</a>
    </main>
</body>
</html>