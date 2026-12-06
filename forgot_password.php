<?php
require __DIR__ . '/includes/app.php';
require_guest();

$error = $success = '';
$email = '';

if (is_post()) {
    csrf_verify();
    $email = mb_strtolower(post('email'));

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Podaj poprawny adres e-mail.';
    } else {
        $st = db()->prepare('SELECT id, first_name, is_active FROM users WHERE email = ?');
        $st->execute([$email]);
        $row = $st->fetch();

        // Bezpieczeństwo: niezależnie czy e-mail istnieje, pokazujemy ten sam komunikat, 
        // aby nie ujawniać, które adresy są zarejestrowane w systemie.
        if ($row && (int)$row['is_active']) {
            $token = bin2hex(random_bytes(32));
            
            // Zapisujemy lub aktualizujemy token dla danego e-maila
            db()->prepare('REPLACE INTO password_resets (email, token, created_at) VALUES (?, ?, NOW())')
                ->execute([$email, $token]);

            // W środowisku produkcyjnym tutaj wysłaliźbyśmy e-mail z linkiem:
            // $resetLink = "https://twojadomena.pl/reset_password.php?token=" . $token;
            // mail($email, "Resetowanie hasła - Aura Fryzur", "Kliknij w link, aby zresetować hasło: " . $resetLink);

            // Na potrzeby środowiska lokalnego / testowego wyświetlamy link bezpośrednio na ekranie:
            $resetLink = 'reset_password.php?token=' . $token;
            send_system_email(
                $email,
                'Resetowanie hasła – Aura Fryzur',
                "Cześć {$row['first_name']},\n\nOtrzymaliśmy prośbę o zresetowanie hasła do Twojego konta.\nAby ustawić nowe hasło, otwórz poniższy link (ważny 1 godzinę):\n{$resetLink}\n\nJeśli to nie Ty wysłałeś prośbę, zignoruj tę wiadomość."
            );
            $success = 'Jeśli podany e-mail istnieje w systemie, wyysłano instrukcje resetowania hasła. '
                     . '<br><br><strong>[Środowisko lokalne]</strong> Link resetujący dla testów: '
                     . '<a href="' . e($resetLink) . '"><strong>Zresetuj hasło</strong></a>';
        } else {
            $success = 'Jeśli podany e-mail istnieje w systemie, wysłano instrukcje resetowania hasła.';
        }
    }
}

page_header('Resetowanie hasła');
?>
<div class="card card-narrow">
    <h1>Nie pamiętasz hasła?</h1>
    <p class="muted">Wpisz swój adres e-mail, a wyślemy Ci link do zresetowania hasła.</p>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= $success ?></div><?php else: ?>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <label>Adres e-mail
            <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email">
        </label>
        <button class="btn" type="submit">Wyślij link resetujący</button>
    </form>
    <?php endif; ?>
    <p class="muted" style="margin-top: 16px;"><a href="login.php">&laquo; Wróć do logowania</a></p>
</div>
<?php page_footer();
