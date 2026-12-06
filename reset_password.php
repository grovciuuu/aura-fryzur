<?php
require __DIR__ . '/includes/app.php';
require_guest();

$token = get_str('token');
$error = '';
$validToken = false;
$email = '';

// Sprawdzenie poprawności i ważności tokenu (np. ważne przez 1 godzinę)
if ($token !== '') {
    $st = db()->prepare('SELECT email, created_at FROM password_resets WHERE token = ?');
    $st->execute([$token]);
    $row = $st->fetch();

    if ($row) {
        $createdAt = new DateTime($row['created_at']);
        $now = new DateTime();
        $interval = $now->diff($createdAt);
        // Token ważny 1 godzinę (0 dni, 0 godzin)
        if ($interval->days === 0 && $interval->h < 1) {
            $validToken = true;
            $email = $row['email'];
        } else {
            // Token wygasł, usuwamy go
            db()->prepare('DELETE FROM password_resets WHERE token = ?')->execute([$token]);
            $error = 'Link resetujący wygasł. Poproś o nowy link.';
        }
    } else {
        $error = 'Nieprawidłowy link resetujący.';
    }
} else {
    $error = 'Brak tokenu resetowania hasła.';
}

$pwErrors = [];

if (is_post() && $validToken) {
    csrf_verify();
    $new = post_raw('new_password');
    $new2 = post_raw('new_password2');

    if ($msg = password_error($new)) {
        $pwErrors['new_password'] = $msg;
    }
    if ($new !== $new2) {
        $pwErrors['new_password2'] = 'Hasła muszą być takie same.';
    }

    if (!$pwErrors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            // Aktualizacja hasła użytkownika
            db()->prepare('UPDATE users SET password_hash = ? WHERE email = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $email]);
            
            // Usunięcie zużytego tokenu
            db()->prepare('DELETE FROM password_resets WHERE email = ?')->execute([$email]);
            
            $pdo->commit();
            flash('success', 'Hasło zostało pomyślnie zmienione. Możesz się zalogować.');
            redirect('login.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }
}

page_header('Nowe hasło');
?>
<div class="card card-narrow">
    <h1>Ustaw nowe hasło</h1>
    <?php if (!$validToken): ?>
        <div class="alert alert-error"><?= e($error !== '' ? $error : 'Nieprawidłowy lub wygasły link.') ?></div>
        <p><a class="btn" href="forgot_password.php">Wyślij nowy link</a></p>
    <?php else: ?>
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" novalidate>
            <?= csrf_field() ?>
            <label>Nowe hasło
                <input type="password" name="new_password" required autocomplete="new-password">
                <small>Min. 8 znaków, w tym litera i cyfra.</small>
                <?= field_error($pwErrors, 'new_password') ?>
            </label>
            <label>Powtórz nowe hasło
                <input type="password" name="new_password2" required autocomplete="new-password">
                <?= field_error($pwErrors, 'new_password2') ?>
            </label>
            <button class="btn" type="submit">Zmień hasło</button>
        </form>
    <?php endif; ?>
</div>
<?php page_footer();
