<?php
require_once __DIR__.'/db.php';
date_default_timezone_set('Africa/Johannesburg');
header('Content-Type: application/json');
$id = (int)($_POST['id'] ?? 0);
try {
    $pdo->beginTransaction();

    $t = $pdo->prepare('SELECT id, is_closed, fuel_days FROM lc_periods WHERE id = ? FOR UPDATE');
    $t->execute([$id]);
    $target = $t->fetch(PDO::FETCH_ASSOC);
    if (!$target || !$target['is_closed']) throw new Exception('That statement is not closed.');

    // every period after this one (closed or open) gets merged back in
    $later = $pdo->prepare('SELECT id, fuel_days FROM lc_periods WHERE start_date > (SELECT start_date FROM lc_periods WHERE id = ?) ORDER BY start_date FOR UPDATE');
    $later->execute([$id]);
    $fuel = (int)$target['fuel_days'];
    foreach ($later->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $pdo->prepare('UPDATE lc_line_period SET period_id = ? WHERE period_id = ?')->execute([$id, $p['id']]);
        if ($fuel === 0 && (int)$p['fuel_days'] > 0) $fuel = (int)$p['fuel_days'];
        $pdo->prepare('DELETE FROM lc_periods WHERE id = ?')->execute([$p['id']]);
    }

    $pdo->prepare('UPDATE lc_periods SET is_closed = FALSE, closed_at = NULL, end_date = NULL, fuel_days = ? WHERE id = ?')->execute([$fuel, $id]);
    $pdo->commit();
    echo json_encode(['ok' => true]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
}