<?php
require __DIR__ . '/includes/functions.php';
$user = require_role(ROLE_CLIENT);          // rezerwować może tylko zalogowany klient

const SLOT_STEP = 30;     // co ile minut proponujemy godziny rozpoczęcia wizyty
const DAYS_AHEAD = 60;    // na ile dni do przodu można rezerwować

$today   = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+' . DAYS_AHEAD . ' days'));

/* =====================================================================
 *  LOGIKA DOSTĘPNOŚCI – serce systemu rezerwacji
 *  Rezerwacja przechodzi kolejno: usługa -> pracownik -> data -> godzina -> potwierdzenie
 * ===================================================================== */

/** "09:30" lub "09:30:00" -> minuty od północy (570) */
function to_min(string $t): int
{
    return (int)substr($t, 0, 2) * 60 + (int)substr($t, 3, 2);
}

/** 570 -> "09:30" */
function min_to_hm(int $m): string
{
    return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
}

/** Aktywna usługa (z kategorią) albo null. */
function load_service(int $id): ?array
{
    return db_one(
        'SELECT s.id, s.name, s.description, s.duration, s.price, c.name AS category
           FROM services s JOIN service_categories c ON c.id = s.category_id
          WHERE s.id = ? AND s.is_active = 1',
        [$id]
    );
}

/** Pracownicy, którzy wykonują daną usługę (tylko aktywni). */
function service_employees(int $serviceId): array
{
    return db_all(
        'SELECT e.id, e.bio, u.first_name, u.last_name
           FROM employees e
           JOIN users u ON u.id = e.user_id
           JOIN employee_services es ON es.employee_id = e.id
          WHERE es.service_id = ? AND e.is_active = 1 AND u.is_active = 1
          ORDER BY u.last_name, u.first_name',
        [$serviceId]
    );
}

/** Godziny pracy pracownika w dniu tygodnia przypadającym na $date. */
function work_windows(int $employeeId, string $date): array
{
    $dayOfWeek = (int)(new DateTime($date))->format('N');      // 1 = poniedziałek ... 7 = niedziela
    return db_all(
        'SELECT start_time, end_time FROM employee_availability WHERE employee_id = ? AND day_of_week = ?',
        [$employeeId, $dayOfWeek]
    );
}

/** Zajęte terminy pracownika w danym dniu (anulowane rezerwacje nie blokują terminu). */
function busy_slots(int $employeeId, string $date): array
{
    return db_all(
        "SELECT start_time, end_time FROM reservations
          WHERE employee_id = ? AND reservation_date = ? AND status <> 'cancelled'",
        [$employeeId, $date]
    );
}

/**
 * Sprawdza, czy wizytę zaczynającą się o $startMin i trwającą $duration minut można zarezerwować.
 * Zwraca komunikat błędu albo null, gdy termin jest wolny. Ta SAMA funkcja służy do wyświetlania
 * wolnych godzin i do ostatecznego sprawdzenia przed zapisem do bazy.
 */
function slot_problem(string $date, int $startMin, int $duration, array $windows, array $busy, DateTimeImmutable $now): ?string
{
    $endMin = $startMin + $duration;

    // 1. nie wolno rezerwować w przeszłości
    $start = new DateTimeImmutable($date . ' ' . min_to_hm($startMin));
    if ($start <= $now) {
        return 'Nie można rezerwować terminu z przeszłości.';
    }

    // 2. cała wizyta musi zmieścić się w godzinach pracy pracownika
    $inside = false;
    foreach ($windows as $w) {
        if ($startMin >= to_min($w['start_time']) && $endMin <= to_min($w['end_time'])) {
            $inside = true;
        }
    }
    if (!$inside) {
        return 'Wybrany termin jest poza godzinami pracy pracownika.';
    }

    // 3. reguła nakładania przedziałów: nowa wizyta zaczyna się przed końcem istniejącej
    //    ORAZ kończy po początku istniejącej (wykrywa każde częściowe i całkowite nałożenie)
    foreach ($busy as $b) {
        if ($startMin < to_min($b['end_time']) && $endMin > to_min($b['start_time'])) {
            return 'Ten termin jest już zajęty.';
        }
    }
    return null;
}

/** Lista wolnych godzin rozpoczęcia (w minutach od północy) dla pracownika i usługi w danym dniu. */
function free_slots(int $employeeId, string $date, int $duration): array
{
    $windows = work_windows($employeeId, $date);
    $busy    = busy_slots($employeeId, $date);
    $now     = new DateTimeImmutable();
    $slots   = [];
    foreach ($windows as $w) {
        for ($m = to_min($w['start_time']); $m + $duration <= to_min($w['end_time']); $m += SLOT_STEP) {
            if (slot_problem($date, $m, $duration, $windows, $busy, $now) === null) {
                $slots[$m] = $m;
            }
        }
    }
    ksort($slots);
    return array_values($slots);
}

function date_in_range(string $d, string $today, string $maxDate): bool
{
    return valid_date($d) && $d >= $today && $d <= $maxDate;
}

function bk(array $params): string
{
    $filtered = array_filter($params, fn($v) => $v !== null && $v !== '');
    return 'booking.php' . ($filtered ? '?' . http_build_query($filtered) : '');
}

/* =====================================================================
 *  ZAPIS REZERWACJI (POST z ekranu potwierdzenia)
 *  Wszystko sprawdzamy ponownie na serwerze – dane z formularza mogły zostać zmienione.
 * ===================================================================== */
if (is_post()) {
    csrf_verify();
    $sid     = post_int('service');
    $eid     = post_int('employee');
    $date    = post('date');
    $time    = post('time');
    $comment = post('comment');

    $service = $sid > 0 ? load_service($sid) : null;
    $empIds  = $service ? array_map('intval', array_column(service_employees($sid), 'id')) : [];
    $problem = null;

    if (!$service) {
        $problem = 'Wybrana usługa jest niedostępna.';
    } elseif (!in_array($eid, $empIds, true)) {
        $problem = 'Wybrany pracownik nie wykonuje tej usługi.';
    } elseif (!date_in_range($date, $today, $maxDate)) {
        $problem = 'Wybierz poprawną datę (od dziś do ' . DAYS_AHEAD . ' dni do przodu).';
    } elseif (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
        $problem = 'Wybierz poprawną godzinę.';
    } elseif (mb_strlen($comment) > 500) {
        $problem = 'Komentarz może mieć maksymalnie 500 znaków.';
    }

    if ($problem === null) {
        $duration = (int)$service['duration'];
        $startMin = to_min($time);
        $pdo = db();
        try {
            $pdo->beginTransaction();
            db_val('SELECT id FROM employees WHERE id = ? FOR UPDATE', [$eid]);

            $problem = slot_problem(
                $date, $startMin, $duration,
                work_windows($eid, $date), busy_slots($eid, $date), new DateTimeImmutable()
            );

            if ($problem === null) {
                db_run(
                    'INSERT INTO reservations (user_id, employee_id, service_id, reservation_date, start_time, end_time, status, comment)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$user['id'], $eid, $sid, $date, $time . ':00', min_to_hm($startMin + $duration) . ':00',
                     'pending', $comment !== '' ? $comment : null]
                );
                $pdo->commit();
                $msgExtra = '';
                if (isset($_POST['send_email'])) {
                    $empRow = db_one('SELECT u.first_name, u.last_name FROM employees e JOIN users u ON u.id = e.user_id WHERE e.id = ?', [$eid]);
                    $empName = $empRow ? ($empRow['first_name'] . ' ' . $empRow['last_name']) : 'Wybrany fryzjer';
                    $endHmStr = min_to_hm($startMin + $duration);
                    $datePl = date('d.m.Y', strtotime($date));
                    $priceStr = money($service['price']);
                    send_system_email(
                        $user['email'],
                        'Potwierdzenie rezerwacji wizyty – Aura Fryzur',
                        "Cześć {$user['first_name']},\n\nDziękujemy za dokonanie rezerwacji w salonie Aura Fryzur.\n\nSzczegóły wizyty:\n- Usługa: {$service['name']}\n- Fryzjer: {$empName}\n- Termin: {$datePl}, godz. {$time}–{$endHmStr}\n- Cena: {$priceStr}\n- Status: Oczekująca na potwierdzenie\n\nPozdrawiamy,\nZespół Aura Fryzur"
                    );
                    $msgExtra = ' Potwierdzenie wysłano również na Twój adres e-mail.';
                }
                flash('success', 'Rezerwacja została zapisana i czeka na potwierdzenie przez salon.' . $msgExtra);
                redirect('client.php');
            }
            $pdo->rollBack();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    flash('error', $problem);
    redirect($service && in_array($eid, $empIds, true) && date_in_range($date, $today, $maxDate)
        ? bk(['service' => $sid, 'employee' => $eid, 'date' => $date])
        : ($service ? bk(['service' => $sid]) : 'booking.php'));
}

/* =====================================================================
 *  WYBÓR KROKÓW (GET) – krok wynika z tego, co już zostało poprawnie wybrane
 * ===================================================================== */
$serviceId = get_int('service');
$service   = $serviceId > 0 ? load_service($serviceId) : null;
$employees = $service ? service_employees($serviceId) : [];

$employee = null;
foreach ($employees as $emp) {
    if ((int)$emp['id'] === get_int('employee')) {
        $employee = $emp;
    }
}

$date      = get_str('date');
$preDate   = date_in_range($date, $today, $maxDate) ? $date : '';
$dateOk    = $employee !== null && $preDate !== '';
$slots     = $dateOk ? free_slots((int)$employee['id'], $preDate, (int)$service['duration']) : [];

$time   = get_str('time');
$timeOk = $dateOk && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) && in_array(to_min($time), $slots, true);

if ($date !== '' && $preDate === '') {
    flash('error', 'Wybierz poprawną datę (od dziś do ' . DAYS_AHEAD . ' dni do przodu).');
}
if ($dateOk && $time !== '' && !$timeOk) {
    flash('error', 'Ten termin nie jest już dostępny. Wybierz inną godzinę.');
}

$step = !$service ? 1 : (!$employee ? 2 : (!$dateOk ? 3 : (!$timeOk ? 4 : 5)));
$stepNames = [1 => 'Usługa', 2 => 'Pracownik', 3 => 'Data', 4 => 'Godzina', 5 => 'Potwierdzenie'];

page_header('Rezerwacja wizyty');
?>
<h1>Rezerwacja wizyty</h1>
<ol class="steps">
    <?php foreach ($stepNames as $n => $name): ?>
        <li class="<?= $n < $step ? 'done' : ($n === $step ? 'active' : '') ?>"><?= $n ?>. <?= e($name) ?></li>
    <?php endforeach; ?>
</ol>

<?php if ($service || $preDate !== ''): ?>
    <p class="muted">
        <?php if ($service): ?>Usługa: <strong><?= e($service['name']) ?></strong> (<?= (int)$service['duration'] ?> min, <?= e(money($service['price'])) ?>)<?php endif; ?>
        <?php if ($employee): ?> &middot; Pracownik: <strong><?= e($employee['first_name'] . ' ' . $employee['last_name']) ?></strong><?php endif; ?>
        <?php if ($preDate !== ''): ?> &middot; Data: <strong><?= e(date('d.m.Y', strtotime($preDate))) ?></strong><?php endif; ?>
        &middot; <a href="booking.php">zacznij od nowa</a>
    </p>
<?php endif; ?>

<?php if ($step === 1):
    /* ---------- Krok 1: wybór usługi (z filtrowaniem po kategorii i dacie z kalendarza) ---------- */
    $categories = db_all('SELECT id, name FROM service_categories ORDER BY name');
    $catFilter  = get_int('category');

    $whereOffer = "s.is_active = 1
        AND EXISTS (SELECT 1 FROM employee_services es
                      JOIN employees e ON e.id = es.employee_id
                      JOIN users u ON u.id = e.user_id
                     WHERE es.service_id = s.id AND e.is_active = 1 AND u.is_active = 1)";
    $offerParams = [];

    if ($catFilter > 0) {
        $whereOffer .= " AND s.category_id = ?";
        $offerParams[] = $catFilter;
    }
    if ($preDate !== '') {
        $dow = (int)(new DateTime($preDate))->format('N');
        $whereOffer .= " AND EXISTS (SELECT 1 FROM employee_services es
                          JOIN employees e ON e.id = es.employee_id
                          JOIN users u ON u.id = e.user_id
                          JOIN employee_availability ea ON ea.employee_id = e.id
                         WHERE es.service_id = s.id AND e.is_active = 1 AND u.is_active = 1 AND ea.day_of_week = ?)";
        $offerParams[] = $dow;
    }

    $offer = db_all(
        "SELECT s.id, s.name, s.duration, s.price, c.name AS category
           FROM services s JOIN service_categories c ON c.id = s.category_id
          WHERE $whereOffer
          ORDER BY c.name, s.name",
        $offerParams
    );
    $byCat = [];
    foreach ($offer as $o) {
        $byCat[$o['category']][] = $o;
    } ?>
    <h2>Wybierz usługę</h2>

    <div class="pills">
        <a href="<?= e(bk(['date' => $preDate])) ?>"<?= $catFilter === 0 ? ' class="active"' : '' ?>>Wszystkie kategorie</a>
        <?php foreach ($categories as $c): ?>
            <a href="<?= e(bk(['category' => (int)$c['id'], 'date' => $preDate])) ?>"<?= $catFilter === (int)$c['id'] ? ' class="active"' : '' ?>><?= e($c['name']) ?></a>
        <?php endforeach; ?>
    </div>

    <form method="get" action="booking.php" class="filters card" style="padding: 16px;">
        <?php if ($catFilter > 0): ?>
            <input type="hidden" name="category" value="<?= (int)$catFilter ?>">
        <?php endif; ?>
        <label>
            Filtruj wg terminu w kalendarzu
            <input type="date" name="date" value="<?= e($preDate) ?>" min="<?= e($today) ?>" max="<?= e($maxDate) ?>" onchange="this.form.submit()">
        </label>
        <div style="display:flex; gap:8px;">
            <button class="btn btn-small" type="submit">Sprawdź dostępność</button>
            <?php if ($catFilter > 0 || $preDate !== ''): ?>
                <a class="btn btn-small btn-secondary" href="booking.php">Pokaż wszystkie</a>
            <?php endif; ?>
        </div>
    </form>

    <?php if (!$byCat): ?><div class="card"><p class="muted">Brak usług dostępnych dla wybranych filtrów.</p></div><?php endif; ?>
    <?php foreach ($byCat as $cat => $list): ?>
        <h3 class="group-title"><?= e($cat) ?></h3>
        <div class="cards">
            <?php foreach ($list as $s): ?>
                <div class="service-card">
                    <h3><?= e($s['name']) ?></h3>
                    <div class="meta"><span><?= (int)$s['duration'] ?> min</span><span class="price"><?= e(money($s['price'])) ?></span></div>
                    <a class="btn" href="<?= e(bk(['service' => $s['id'], 'date' => $preDate])) ?>">Wybierz</a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

<?php elseif ($step === 2): /* ---------- Krok 2: wybór pracownika (tylko tacy, którzy wykonują usługę) ---------- */ ?>
    <h2>Wybierz pracownika</h2>
    <?php if (!$employees): ?>
        <div class="card"><p class="muted">Żaden pracownik nie wykonuje teraz tej usługi.</p></div>
    <?php endif; ?>
    <div class="cards">
        <?php foreach ($employees as $emp):
            $worksOnPreDate = true;
            if ($preDate !== '') {
                $worksOnPreDate = count(work_windows((int)$emp['id'], $preDate)) > 0;
            }
        ?>
            <div class="service-card">
                <h3><?= e($emp['first_name'] . ' ' . $emp['last_name']) ?></h3>
                <p class="muted"><?= e((string)$emp['bio']) ?></p>
                <?php if ($preDate !== ''): ?>
                    <p class="muted" style="font-size:0.85rem;">
                        <?= $worksOnPreDate ? '&#10003; Pracuje w dniu ' . e(date('d.m.Y', strtotime($preDate))) : '&#10007; Nie pracuje w wybranym dniu' ?>
                    </p>
                <?php endif; ?>
                <a class="btn" href="<?= e(bk(['service' => $serviceId, 'employee' => $emp['id'], 'date' => $worksOnPreDate ? $preDate : ''])) ?>">Wybierz</a>
            </div>
        <?php endforeach; ?>
    </div>

<?php elseif ($step === 3):
    /* ---------- Krok 3: wybór daty (interaktywny kalendarz + wybór z formularza) ---------- */
    $schedule = db_all('SELECT day_of_week, start_time, end_time FROM employee_availability
                         WHERE employee_id = ? ORDER BY day_of_week, start_time', [(int)$employee['id']]);
    $workDays = array_unique(array_map(fn($r) => (int)$r['day_of_week'], $schedule));
    ?>
    <h2>Wybierz datę z kalendarza</h2>
    <div class="grid-2">
        <div class="card">
            <h3>Szybki wybór z kalendarza (najbliższe 28 dni)</h3>
            <?php if (!$schedule): ?>
                <p class="muted">Ten pracownik nie ma jeszcze ustawionych godzin pracy.</p>
            <?php else: ?>
                <div class="calendar-grid">
                    <?php
                    $shortDays = [1 => 'Pn', 2 => 'Wt', 3 => 'Śr', 4 => 'Cz', 5 => 'Pt', 6 => 'Sb', 7 => 'Nd'];
                    foreach ($shortDays as $sd): ?>
                        <div class="cal-head"><?= e($sd) ?></div>
                    <?php endforeach;

                    $startObj = new DateTimeImmutable($today);
                    $firstDow = (int)$startObj->format('N');
                    for ($pad = 1; $pad < $firstDow; $pad++): ?>
                        <div class="cal-day cal-empty"></div>
                    <?php endfor;

                    for ($d = 0; $d < 28; $d++):
                        $curr = $startObj->modify("+{$d} days");
                        $dStr = $curr->format('Y-m-d');
                        $dow  = (int)$curr->format('N');
                        $isWorkDay = in_array($dow, $workDays, true);
                        $hasFree = $isWorkDay && count(free_slots((int)$employee['id'], $dStr, (int)$service['duration'])) > 0;
                        if ($hasFree): ?>
                            <a class="cal-day cal-avail" href="<?= e(bk(['service' => $serviceId, 'employee' => $employee['id'], 'date' => $dStr])) ?>" title="Dostępne terminy: <?= e($curr->format('d.m.Y')) ?>">
                                <strong><?= e($curr->format('d')) ?></strong>
                                <small><?= e($curr->format('m')) ?></small>
                            </a>
                        <?php else: ?>
                            <span class="cal-day cal-off" title="Brak wolnych terminów">
                                <strong><?= e($curr->format('d')) ?></strong>
                                <small><?= e($curr->format('m')) ?></small>
                            </span>
                        <?php endif;
                    endfor; ?>
                </div>
                <p class="muted" style="font-size:0.85rem; margin-top:10px;">
                    <span class="cal-legend-avail"></span> Dni z wolnymi terminami
                </p>
            <?php endif; ?>

            <hr style="border:0; border-top:1px solid var(--border); margin: 18px 0;">

            <form method="get" action="booking.php">
                <input type="hidden" name="service" value="<?= (int)$serviceId ?>">
                <input type="hidden" name="employee" value="<?= (int)$employee['id'] ?>">
                <label>Lub wybierz dowolną datę (do <?= DAYS_AHEAD ?> dni)
                    <input type="date" name="date" value="<?= e($date) ?>" min="<?= e($today) ?>" max="<?= e($maxDate) ?>" required>
                </label>
                <button class="btn" type="submit">Pokaż wolne godziny</button>
            </form>
        </div>
        <div class="card">
            <h3>Godziny pracy pracownika</h3>
            <?php if (!$schedule): ?>
                <p class="muted">Ten pracownik nie ma jeszcze ustawionych godzin pracy.</p>
            <?php else: ?>
                <ul class="plain">
                    <?php foreach ($schedule as $s): ?>
                        <li><?= e(DAYS[(int)$s['day_of_week']]) ?>: <?= e(hm($s['start_time'])) ?>–<?= e(hm($s['end_time'])) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

<?php elseif ($step === 4): /* ---------- Krok 4: wybór godziny (tylko wolne terminy) ---------- */ ?>
    <h2>Wybierz godzinę – <?= e(DAYS[(int)date('N', strtotime($preDate))]) ?>, <?= e(date('d.m.Y', strtotime($preDate))) ?></h2>
    <div class="card">
        <?php if (!$slots): ?>
            <p class="muted">Brak wolnych godzin tego dnia (pracownik nie pracuje lub wszystkie terminy są zajęte).</p>
        <?php else: ?>
            <div class="slots">
                <?php foreach ($slots as $m): ?>
                    <a class="slot" href="<?= e(bk(['service' => $serviceId, 'employee' => $employee['id'], 'date' => $preDate, 'time' => min_to_hm($m)])) ?>"><?= e(min_to_hm($m)) ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <p><a class="btn btn-secondary" href="<?= e(bk(['service' => $serviceId, 'employee' => $employee['id']])) ?>">Zmień datę</a></p>
    </div>

<?php else: /* ---------- Krok 5: potwierdzenie ---------- */
    $endHm = min_to_hm(to_min($time) + (int)$service['duration']); ?>
    <h2>Potwierdź rezerwację</h2>
    <div class="card card-narrow">
        <dl class="detail">
            <dt>Usługa</dt><dd><?= e($service['name']) ?></dd>
            <dt>Pracownik</dt><dd><?= e($employee['first_name'] . ' ' . $employee['last_name']) ?></dd>
            <dt>Termin</dt><dd><?= e(date('d.m.Y', strtotime($preDate))) ?>, <?= e($time) ?>–<?= e($endHm) ?></dd>
            <dt>Cena</dt><dd><?= e(money($service['price'])) ?></dd>
        </dl>
        <form method="post" action="booking.php" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="service" value="<?= (int)$serviceId ?>">
            <input type="hidden" name="employee" value="<?= (int)$employee['id'] ?>">
            <input type="hidden" name="date" value="<?= e($preDate) ?>">
            <input type="hidden" name="time" value="<?= e($time) ?>">
            <label>Komentarz do wizyty (opcjonalnie)
                <textarea name="comment" rows="3" maxlength="500"></textarea>
            </label>
            <label class="check" style="margin-bottom: 14px;">
                <input type="checkbox" name="send_email" value="1" checked>
                Wyślij potwierdzenie rezerwacji na adres e-mail (<?= e($user['email']) ?>)
            </label>
            <button class="btn" type="submit">Potwierdzam rezerwację</button>
            <a class="btn btn-secondary" href="<?= e(bk(['service' => $serviceId, 'employee' => $employee['id'], 'date' => $preDate])) ?>">Zmień godzinę</a>
        </form>
    </div>
<?php endif;
page_footer();
