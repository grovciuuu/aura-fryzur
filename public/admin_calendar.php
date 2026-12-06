<?php
require __DIR__ . '/includes/admin_helpers.php';
require_role(ROLE_ADMIN);

$today = date('Y-m-d');
$date  = get_str('date');
if (!valid_date($date)) {
    $date = $today;
}

$employees = db_all(
    'SELECT e.id, e.is_active, u.first_name, u.last_name
       FROM employees e JOIN users u ON u.id = e.user_id
      ORDER BY u.last_name, u.first_name'
);

$empFilter = get_int('employee');
$dayOfWeek = (int)(new DateTime($date))->format('N');

// Godziny pracy wszystkich (lub wybranego) pracowników w wybranym dniu tygodnia
$availParams = [$dayOfWeek];
$availWhere  = 'ea.day_of_week = ?';
if ($empFilter > 0) {
    $availWhere .= ' AND ea.employee_id = ?';
    $availParams[] = $empFilter;
}
$availRows = db_all(
    "SELECT ea.employee_id, ea.start_time, ea.end_time, u.first_name, u.last_name, e.is_active
       FROM employee_availability ea
       JOIN employees e ON e.id = ea.employee_id
       JOIN users u ON u.id = e.user_id
      WHERE $availWhere
      ORDER BY u.last_name, u.first_name, ea.start_time",
    $availParams
);

// Rezerwacje w wybranym dniu
$resParams = [$date];
$resWhere  = "r.reservation_date = ? AND r.status <> 'cancelled'";
if ($empFilter > 0) {
    $resWhere .= ' AND r.employee_id = ?';
    $resParams[] = $empFilter;
}
$reservations = db_all(
    'SELECT ' . RESERVATION_COLS . RESERVATION_FROM .
    " WHERE $resWhere ORDER BY r.start_time, eu.last_name",
    $resParams
);

$prevDate = date('Y-m-d', strtotime($date . ' -1 day'));
$nextDate = date('Y-m-d', strtotime($date . ' +1 day'));

admin_header('Kalendarz i grafik', 'calendar');
?>
<div class="toolbar">
    <h1>Kalendarz i grafik salonu</h1>
    <div style="display:flex; gap:8px;">
        <a class="btn btn-small btn-secondary" href="admin_calendar.php?date=<?= e($prevDate) ?><?= $empFilter ? '&employee=' . $empFilter : '' ?>">&laquo; Poprzedni dzień</a>
        <a class="btn btn-small btn-secondary" href="admin_calendar.php?date=<?= e($today) ?><?= $empFilter ? '&employee=' . $empFilter : '' ?>">Dziś</a>
        <a class="btn btn-small btn-secondary" href="admin_calendar.php?date=<?= e($nextDate) ?><?= $empFilter ? '&employee=' . $empFilter : '' ?>">Następny dzień &raquo;</a>
    </div>
</div>

<form method="get" action="admin_calendar.php" class="filters">
    <label>Data <input type="date" name="date" value="<?= e($date) ?>" onchange="this.form.submit()"></label>
    <label>Fryzjer
        <select name="employee" onchange="this.form.submit()">
            <option value="0">Wszyscy fryzjerzy</option>
            <?php foreach ($employees as $emp): ?>
                <option value="<?= (int)$emp['id'] ?>"<?= (int)$emp['id'] === $empFilter ? ' selected' : '' ?>>
                    <?= e($emp['first_name'] . ' ' . $emp['last_name']) ?><?= $emp['is_active'] ? '' : ' (nieaktywny)' ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <button class="btn" type="submit">Pokaż</button>
</form>

<div class="grid-2">
    <div class="card">
        <h2>Grafik pracy (<?= e(DAYS[$dayOfWeek]) ?>, <?= e(date('d.m.Y', strtotime($date))) ?>)</h2>
        <?php if (!$availRows): ?>
            <p class="muted">Żaden z wybranych fryzjerów nie pracuje w tym dniu tygodnia.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th>Fryzjer</th><th>Godziny pracy</th><th>Zarządzaj</th></tr></thead>
                    <tbody>
                    <?php foreach ($availRows as $a): ?>
                        <tr>
                            <td><strong><?= e($a['first_name'] . ' ' . $a['last_name']) ?></strong></td>
                            <td><?= e(hm($a['start_time'])) ?>–<?= e(hm($a['end_time'])) ?></td>
                            <td><a class="btn btn-small btn-secondary" href="admin_employees.php?id=<?= (int)$a['employee_id'] ?>">Edytuj grafik</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <p style="margin-top: 14px;" class="muted">Aby zmienić stałe godziny pracy pracownika, przejdź do jego karty w zakładce <a href="admin_employees.php">Pracownicy</a>.</p>
    </div>

    <div class="card">
        <h2>Zaplanowane wizyty (<?= e(date('d.m.Y', strtotime($date))) ?>)</h2>
        <?php if (!$reservations): ?>
            <p class="muted">Brak aktywnych rezerwacji w wybranym dniu.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th>Godzina</th><th>Fryzjer</th><th>Usługa</th><th>Klient</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($reservations as $r): ?>
                        <tr>
                            <td><strong><?= e(hm($r['start_time'])) ?>–<?= e(hm($r['end_time'])) ?></strong></td>
                            <td><?= e($r['e_first'] . ' ' . $r['e_last']) ?></td>
                            <td><?= e($r['service']) ?></td>
                            <td><?= e($r['c_first'] . ' ' . $r['c_last']) ?></td>
                            <td><?= status_badge($r['status']) ?></td>
                            <td class="actions"><a href="admin_reservations.php?id=<?= (int)$r['id'] ?>">Szczegóły</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php admin_footer();
