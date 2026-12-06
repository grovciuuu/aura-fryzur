# System Rezerwacji Wizyt - Salon Fryzjerski (Aura Fryzur)

Kompleksowa aplikacja webowa do zarządzania rezerwacjami wizyt w salonie fryzjerskim, stworzona w języku PHP oraz bazie danych MySQL.

## Główne Funkcjonalności

### Klient:

* **Rejestracja i logowanie:** Walidacja danych, powiadomienia e-mail oraz system bezpiecznego resetowania hasła.

* **Kreator rezerwacji (5 kroków):** Wybór usługi (z filtrowaniem po kategoriach i kalendarzu), wybór pracownika, wybór daty, wybór wolnego slotu godzinowego oraz potwierdzenie wizyty.

* **Panel klienta:** Historia rezerwacji, podgląd nadchodzących wizyt, odwoływanie terminów oraz edycja profilu.

### Pracownik (Fryzjer):

* Podgląd osobistego grafiku pracy i zaplanowanych wizyt oraz zarządzanie ich statusami.

### Administrator:

* **Dashboard i kalendarz:** Zaawansowany widok kalendarza dziennego oraz statystyki salonu.

* **Zarządzanie:** Pełna kontrola nad usługami, kategoriami, pracownikami, godzinami pracy oraz kontami użytkowników.

## Struktura Projektu

```
/
├── database/database.sql        # Skrypt bazy danych
├── public/                      # Katalog główny serwera (Document Root)
│   ├── css/style.css            # Arkusz stylów (Modern UI)
│   ├── js/confirm.js            # Skrypty JavaScript
│   ├── includes/app.php         # Konfiguracja, PDO, sesje i powiadomienia
│   ├── index.php                # Strona główna
│   ├── services.php             # Oferta usług
│   ├── booking.php              # Silnik rezerwacji
│   ├── client.php               # Panel klienta
│   ├── employee.php             # Panel pracownika
│   └── admin.php                # Panel administratora (oraz podstrony zarządzania)
└── README.md
```

## Bezpieczeństwo

* Ochrona przed atakami CSRF w formularzach.

* Bezpieczne haszowanie haseł (`password_hash` / `password_verify`).

* Sparametryzowane zapytania PDO (ochrona przed SQL Injection).

* Rygorystyczna kontrola dostępu oparta na rolach (`client`, `employee`, `admin`).

## Stos Technologiczny

* **Backend:** PHP 8+ (PDO)

* **Baza danych:** MySQL / MariaDB (InnoDB)

* **Frontend:** HTML5, CSS3 (Flexbox/Grid, Responsive Design), JavaScript (Vanilla)

## Dane Testowe do Logowania

| Rola | Adres E-mail | Hasło |
| :--- | :--- | :--- |
| **Administrator** | `admin@salon.pl` | `haslo123` |
| **Pracownik** | `marta.fryzjer@salon.pl` | `haslo123` |
| **Klient** | `julia.klient@example.com` | `haslo123` |

## Uruchomienie

1. Zaimportuj plik `database/database.sql` do swojej bazy MySQL.

2. Wgraj pliki projektu, kierując katalog główny serwera (Document Root) na folder **`public/`**.

3. Skonfiguruj dane połączenia z bazą w pliku `public/includes/config.php` (na serwerze produkcyjnym) lub skorzystaj z domyślnych ustawień lokalnych XAMPP (`localhost` / `root` / brak hasła).