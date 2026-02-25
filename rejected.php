<?php
require_once 'functions.php';
$links = loadLinks(__DIR__ . '/links.txt');
$rejected = loadSimpleList(__DIR__ . '/rejected.txt');
?>
<!doctype html>
<html lang="pl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Odrzucone</title>
<style>
body{font-family:system-ui;background:#000;color:#fff;padding:20px}
a{color:#00d4ff}
.item{background:#111;border-radius:12px;padding:12px;margin:10px 0}
img{max-width:240px;border-radius:10px;display:block;margin:8px 0}
small{color:#888}
</style>
</head>
<body>
<h1>Odrzucone (<?= count($rejected) ?>)</h1>
<p><a href="index.php">← Wróć</a></p>

<?php foreach ($rejected as $url):
    $key = md5($url);
    $item = $links[$key] ?? ['name'=>$url,'url'=>$url,'date'=>'','image'=>''];
?>
<div class="item">
    <div><strong><?= htmlspecialchars($item['name'] ?? $url) ?></strong></div>
    <?php if (!empty($item['image'])): ?>
        <img src="<?= htmlspecialchars($item['image']) ?>" alt="">
    <?php endif; ?>
    <div><a href="<?= htmlspecialchars($url) ?>" target="_blank"><?= htmlspecialchars($url) ?></a></div>
    <?php if (!empty($item['date'])): ?><small><?= htmlspecialchars($item['date']) ?></small><?php endif; ?>
</div>
<?php endforeach; ?>

</body>
</html>
