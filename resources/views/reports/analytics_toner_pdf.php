<?php
/**
 * @var \Illuminate\Support\Collection<int, \App\Models\TonerReading> $readings
 * @var array<string, string> $filters
 * @var string $generatedAt
 * @var bool $truncated
 * @var int $totalCount
 * @var int $includedCount
 */
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Аналитика — история уровня тонера</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
        h1 { margin: 0 0 8px; font-size: 16px; }
        .meta { margin: 0 0 10px; color: #444; font-size: 10px; }
        .filters { margin: 0 0 10px; font-size: 10px; }
        .filters span { display: inline-block; margin-right: 10px; margin-bottom: 3px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #bbb; padding: 3px 4px; vertical-align: top; word-wrap: break-word; }
        th { background: #f2f2f2; text-align: left; }
    </style>
</head>
<body>
<h1>История уровня тонера</h1>
<p class="meta">Сформировано: <?= e($generatedAt) ?></p>
<?php if (! empty($truncated)) { ?>
<p class="meta">В PDF включены последние <?= (int) $includedCount ?> записей из <?= (int) $totalCount ?>. Уточните фильтры по дате/устройству или скачайте CSV для полной выгрузки.</p>
<?php } ?>
<div class="filters">
    <span><strong>Дата с:</strong> <?= e($filters['date_from']) ?></span>
    <span><strong>Дата по:</strong> <?= e($filters['date_to']) ?></span>
    <span><strong>Устройство:</strong> <?= e($filters['device']) ?></span>
</div>

<table>
    <thead>
    <tr>
        <th style="width:12%">Дата/время</th>
        <th style="width:12%">Инв.</th>
        <th style="width:10%">IP</th>
        <th style="width:16%">Модель</th>
        <th style="width:12%">Напечатано, стр.</th>
        <th style="width:36%">Сводка</th>
    </tr>
    </thead>
    <tbody>
    <?php if ($readings->isEmpty()) { ?>
        <tr>
            <td colspan="6">Нет записей по заданным условиям.</td>
        </tr>
    <?php } else { ?>
        <?php foreach ($readings as $r) {
            $pages = $r->pages_printed_resolved;
            $pagesLabel = $pages !== null ? number_format($pages, 0, '', ' ') : '—';
            ?>
        <tr>
            <td><?= e($r->created_at?->format('d.m.Y H:i') ?? '') ?></td>
            <td><?= e((string) ($r->device?->inv ?? '')) ?></td>
            <td><?= e((string) ($r->ip ?? '')) ?></td>
            <td><?= e((string) ($r->model_label ?? '')) ?></td>
            <td><?= e($pagesLabel) ?></td>
            <td><?= e((string) ($r->summary ?? '')) ?></td>
        </tr>
        <?php } ?>
    <?php } ?>
    </tbody>
</table>
</body>
</html>
