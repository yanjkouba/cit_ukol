<?php
// index.php — Simple PHP + MongoDB blog with login (admin / secret)

// ---- CONFIG ----
$mongoUser = 'admin';
$mongoPass = 'secret';
$mongoHost = '127.0.0.1';
$mongoPort = 27017;
$authDb    = 'admin'; // the authentication DB
$dbName    = 'blog';
$collName  = 'posts';

// Build connection URI
$mongoUri = sprintf(
    'mongodb://%s:%s@%s:%d/%s',
    urlencode($mongoUser),
    urlencode($mongoPass),
    $mongoHost,
    $mongoPort,
    $authDb
);

// ---- HELPER ----
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// ---- CHECK EXTENSION ----
if (!extension_loaded('mongodb')) {
    http_response_code(500);
    echo "<h1>MongoDB PHP extension missing</h1>";
    echo "<pre>sudo apt install php-pear php-dev\nsudo pecl install mongodb\n</pre>";
    exit;
}

// ---- HANDLE POST (save new blog text) ----
$err = $ok = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $text = trim($_POST['text'] ?? '');
    if ($text === '') {
        $err = 'Text cannot be empty.';
    } else {
        try {
            $manager = new MongoDB\Driver\Manager($mongoUri);

            $bulk = new MongoDB\Driver\BulkWrite();
            $doc  = [
                'text'      => $text,
                'createdAt' => new MongoDB\BSON\UTCDateTime((int)(microtime(true) * 1000)),
                'ip'        => $_SERVER['REMOTE_ADDR'] ?? null,
            ];
            $bulk->insert($doc);
            $result = $manager->executeBulkWrite("$dbName.$collName", $bulk);

            if ($result->getInsertedCount() === 1) $ok = 'Saved!';
            else $err = 'Insert failed.';
        } catch (Throwable $ex) {
            $err = 'DB error: ' . e($ex->getMessage());
        }
    }
}

// ---- LOAD POSTS ----
$posts = [];
try {
    $manager = new MongoDB\Driver\Manager($mongoUri);
    $query = new MongoDB\Driver\Query([], ['sort' => ['createdAt' => -1], 'limit' => 50]);
    $cursor = $manager->executeQuery("$dbName.$collName", $query);

    foreach ($cursor as $doc) {
        $time = '';
        if (isset($doc->createdAt) && $doc->createdAt instanceof MongoDB\BSON\UTCDateTime) {
            $time = $doc->createdAt->toDateTime()->format('Y-m-d H:i:s');
        }
        $posts[] = [
            'text' => (string)($doc->text ?? ''),
            'time' => $time,
        ];
    }
} catch (Throwable $ex) {
    $err = $err ?: ('DB error: ' . e($ex->getMessage()));
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Mini PHP Blog (MongoDB auth)</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
body{margin:0;font-family:system-ui,Arial;background:#0f172a;color:#e2e8f0}
.container{max-width:800px;margin:40px auto;padding:0 16px}
h1{margin-bottom:16px}
textarea{width:100%;min-height:120px;border:1px solid #1f2937;border-radius:8px;padding:8px;background:#0b1220;color:#e2e8f0}
button{background:#22c55e;color:#052e16;border:0;padding:10px 14px;border-radius:8px;font-weight:700;cursor:pointer}
.card{background:#0b1220;border:1px solid #1f2937;border-radius:10px;padding:10px;margin-top:10px}
.meta{font-size:12px;color:#94a3b8;margin-bottom:4px}
.msg{padding:10px;border-radius:8px;margin-bottom:10px}
.msg.ok{background:#052e16;color:#86efac}
.msg.err{background:#2a0f10;color:#fecaca}
</style>
</head>
<body>
<div class="container">
<h1>Mini PHP Blog (MongoDB with login)</h1>

<?php if ($ok): ?><div class="msg ok"><?= e($ok) ?></div><?php endif; ?>
<?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>

<form method="post">
  <textarea name="text" placeholder="Write your blog text here..." required></textarea>
  <br><button type="submit">Publish</button>
</form>

<h2>Recent posts</h2>
<?php if (!$posts): ?>
  <p>No posts yet.</p>
<?php else: ?>
  <?php foreach ($posts as $p): ?>
    <div class="card">
      <div class="meta"><?= e($p['time']) ?></div>
      <div><?= nl2br(e($p['text'])) ?></div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
</div>
</body>
</html>
