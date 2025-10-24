<?php
// index.php — Simple one-file PHP + MongoDB blog (text-only)

// ---- CONFIG ----
$mongoUri = 'mongodb://127.0.0.1:27017';
$dbName   = 'blog';
$collName = 'posts';

// ---- HELPER: basic HTML escape ----
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// ---- CHECK EXTENSION ----
if (!extension_loaded('mongodb')) {
    http_response_code(500);
    echo "<h1>MongoDB PHP extension missing</h1>";
    echo "<p>Please install it (Ubuntu example):</p>";
    echo "<pre>sudo apt update && sudo apt install -y php-pear php-dev\nsudo pecl install mongodb\n# then enable:\necho \"extension=mongodb.so\" | sudo tee /etc/php/" . PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION . "/apache2/conf.d/30-mongodb.ini\nsudo systemctl restart apache2</pre>";
    exit;
}

// ---- HANDLE POST (save new blog text) ----
$err = $ok = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $text = trim($_POST['text'] ?? '');
    if ($text === '') {
        $err = 'Text cannot be empty.';
    } elseif (mb_strlen($text) > 50000) {
        $err = 'Text is too long (max 50k chars).';
    } else {
        try {
            $manager = new MongoDB\Driver\Manager($mongoUri);

            $bulk = new MongoDB\Driver\BulkWrite();
            $doc  = [
                'text'      => $text,
                'createdAt' => new MongoDB\BSON\UTCDateTime((int) (microtime(true) * 1000)),
                'ip'        => $_SERVER['REMOTE_ADDR'] ?? null,
                'ua'        => $_SERVER['HTTP_USER_AGENT'] ?? null,
            ];
            $bulk->insert($doc);

            $result = $manager->executeBulkWrite("$dbName.$collName", $bulk);
            if ($result->getInsertedCount() === 1) {
                $ok = 'Saved!';
            } else {
                $err = 'Insert failed.';
            }
        } catch (Throwable $ex) {
            $err = 'DB error: ' . e($ex->getMessage());
        }
    }
}

// ---- LOAD LAST 50 POSTS ----
$posts = [];
try {
    $manager = new MongoDB\Driver\Manager($mongoUri);
    $query   = new MongoDB\Driver\Query(
        [], ['sort' => ['createdAt' => -1], 'limit' => 50]
    );
    $cursor  = $manager->executeQuery("$dbName.$collName", $query);
    foreach ($cursor as $doc) {
        $t = '';
        if (isset($doc->createdAt) && $doc->createdAt instanceof MongoDB\BSON\UTCDateTime) {
            $t = $doc->createdAt->toDateTime()->setTimezone(new DateTimeZone(date_default_timezone_get()));
        }
        $posts[] = [
            'text' => (string) ($doc->text ?? ''),
            'time' => $t ? $t->format('Y-m-d H:i:s') : '',
            'id'   => (string) ($doc->_id ?? ''),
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
<title>Mini PHP Blog (MongoDB)</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  :root{--bg:#0f172a;--panel:#0b1220;--border:#1f2937;--text:#e2e8f0;--muted:#94a3b8;--accent:#22c55e;}
  *{box-sizing:border-box} body{margin:0;background:var(--bg);color:var(--text);font:16px/1.5 system-ui,Segoe UI,Roboto,Arial}
  .wrap{max-width:860px;margin:40px auto;padding:0 16px}
  h1{margin:0 0 16px}
  form{display:grid;gap:10px;margin:16px 0 24px}
  textarea{width:100%;min-height:140px;padding:12px;border-radius:10px;border:1px solid var(--border);background:var(--panel);color:var(--text)}
  button{justify-self:start;padding:10px 14px;border:0;border-radius:10px;background:var(--accent);color:#052e16;font-weight:700;cursor:pointer}
  .msg{padding:10px 12px;border-radius:10px;margin:12px 0}
  .msg.ok{background:#052e16;color:#86efac;border:1px solid #14532d}
  .msg.err{background:#2a0f10;color:#fecaca;border:1px solid #7f1d1d}
  .card{border:1px solid var(--border);background:var(--panel);border-radius:12px;padding:12px;margin:10px 0}
  .meta{font-size:12px;color:var(--muted);margin-bottom:6px}
  pre{white-space:pre-wrap;word-wrap:break-word;margin:0}
  .footer{margin:32px 0;color:var(--muted);font-size:12px}
</style>
</head>
<body>
  <div class="wrap">
    <h1>Mini PHP Blog (MongoDB)</h1>

    <?php if ($ok): ?><div class="msg ok"><?= e($ok) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="msg err"><?= $err ?></div><?php endif; ?>

    <form method="post" action="">
      <label for="text">Your post (text only):</label>
      <textarea id="text" name="text" required placeholder="Write something..."></textarea>
      <button type="submit">Publish</button>
    </form>

    <h2>Latest posts</h2>
    <?php if (!$posts): ?>
      <p class="meta">No posts yet.</p>
    <?php else: ?>
      <?php foreach ($posts as $p): ?>
        <article class="card">
          <div class="meta"><?= e($p['time']) ?> · id <?= e($p['id']) ?></div>
          <pre><?= e($p['text']) ?></pre>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>

    <p class="footer">Stored in MongoDB at <code><?= e($mongoUri) ?></code>, db <code><?= e($dbName) ?></code>, collection <code><?= e($collName) ?></code>.</p>
  </div>
</body>
</html>
