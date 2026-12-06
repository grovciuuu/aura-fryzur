<?php
require __DIR__ . '/includes/functions.php';

/* Publiczna oferta: widoczne są tylko aktywne usługi (nie trzeba być zalogowanym) */
$categories = db_all('SELECT id, name FROM service_categories ORDER BY name');
$catId         = get_int('category');
$availableOnly = get_int('available') === 1;
$dateFilter    = get_str('date');
$hasDateFilter = $dateFilter !== '' && valid_date($dateFilter);

if ($dateFilter !== '' && !$hasDateFilter) {
    flash('error', 'Podaj poprawną datę filtrowania.');
}

$where  = 's.is_active = 1';
$params = [];

if ($catId > 0) { // filtrowanie oferty według kategorii
    $where .= ' AND s.category_id = ?';
    $params[] = $catId;
}

if ($availableOnly) { // filtrowanie tylko dostępnych usług (przynajmniej 1 aktywny fryzjer)
    $where .= ' AND EXISTS (
        SELECT 1
          FROM employee_services es
          JOIN employees e ON e.id = es.employee_id
          JOIN users u ON u.id = e.user_id
         WHERE es.service_id = s.id AND e.is_active = 1 AND u.is_active = 1
    )';
}

if ($hasDateFilter) { // filtrowanie wg wybranej daty (czy jakikolwiek fryzjer pracuje w tym dniu tygodnia)
    $dayOfWeek = (int)(new DateTime($dateFilter))->format('N');
    $where .= ' AND EXISTS (
        SELECT 1
          FROM employee_services es
          JOIN employees e ON e.id = es.employee_id
          JOIN users u ON u.id = e.user_id
          JOIN employee_availability ea ON ea.employee_id = e.id
         WHERE es.service_id = s.id
           AND e.is_active = 1
           AND u.is_active = 1
           AND ea.day_of_week = ?
    )';
    $params[] = $dayOfWeek;
}

$rows = db_all(
    "SELECT s.id, s.name, s.description, s.duration, s.price, c.name AS category,
            (SELECT COUNT(*)
               FROM employee_services es
               JOIN employees e ON e.id = es.employee_id
               JOIN users u ON u.id = e.user_id
              WHERE es.service_id = s.id AND e.is_active = 1 AND u.is_active = 1) AS emp_count
       FROM services s JOIN service_categories c ON c.id = s.category_id
      WHERE $where ORDER BY c.name, s.name",
    $params
);

// Grupowanie usług według kategorii
$grouped = [];
foreach ($rows as $r) {
    $grouped[$r['category']][] = $r;
}

$user = current_user();
$canBook = $user === null || $user['role'] === ROLE_CLIENT;   // przycisk "Zarezerwuj" tylko dla gości i klientów
$today = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+60 days'));

page_header('Oferta usług');
?>
<h1>Oferta usług</h1>

<div class="pills">
    <a href="<?= e('services.php' . qs(['category' => null])) ?>"<?= $catId === 0 ? ' class="active"' : '' ?>>Wszystkie</a>
    <?php foreach ($categories as $c): ?>
        <a href="<?= e('services.php' . qs(['category' => (int)$c['id']])) ?>"<?= $catId === (int)$c['id'] ? ' class="active"' : '' ?>><?= e($c['name']) ?></a>
    <?php endforeach; ?>
</div>

<form method="get" action="services.php" class="filters card" style="padding: 16px;">
    <?php if ($catId > 0): ?>
        <input type="hidden" name="category" value="<?= (int)$catId ?>">
    <?php endif; ?>
    <label>
        Dostępność w dniu (kalendarz)
        <input type="date" name="date" value="<?= e($hasDateFilter ? $dateFilter : '') ?>" min="<?= e($today) ?>" max="<?= e($maxDate) ?>" onchange="this.form.submit()">
    </label>
    <label class="check" style="padding-bottom: 10px;">
        <input type="checkbox" name="available" value="1" <?= $availableOnly ? 'checked' : '' ?> onchange="this.form.submit()">
        Tylko usługi z dostępnymi fryzjerami
    </label>
    <div style="display:flex; gap:8px;">
        <button class="btn btn-small" type="submit">Filtruj</button>
        <?php if ($catId > 0 || $availableOnly || $hasDateFilter): ?>
            <a class="btn btn-small btn-secondary" href="services.php">Wyczyść filtry</a>
        <?php endif; ?>
    </div>
</form>

<?php if (!$grouped): ?>
    <div class="card"><p class="muted">Brak usług spełniających wybrane kryteria filtrowania.</p></div>
<?php endif; ?>

<?php foreach ($grouped as $category => $services): ?>
    <h2><?= e($category) ?></h2>
    <div class="cards">
        <?php foreach ($services as $s): ?>
            <div class="service-card">
                <h3><?= e($s['name']) ?></h3>
                <p class="muted"><?= e((string)$s['description']) ?></p>
                <div class="meta">
                    <span><?= (int)$s['duration'] ?> min</span>
                    <span class="price"><?= e(money($s['price'])) ?></span>
                </div>
                <div class="muted">
                    <?= (int)$s['emp_count'] > 0
                        ? 'Dostępni fryzjerzy: ' . (int)$s['emp_count']
                        : 'Chwilowo niedostępna' ?>
                </div>
                <?php if ($canBook && (int)$s['emp_count'] > 0):
                    $bookParams = ['service' => (int)$s['id']];
                    if ($hasDateFilter) {
                        $bookParams['date'] = $dateFilter;
                    }
                ?>
                    <a class="btn" href="booking.php?<?= e(http_build_query($bookParams)) ?>">Zarezerwuj</a>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>
<?php page_footer();
