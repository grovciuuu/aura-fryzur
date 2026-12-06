# System Rezerwacji Wizyt - Salon Fryzjerski (Aura Fryzur)

Kompleksowa aplikacja webowa do zarządzania rezerwacjami wizyt w salonie fryzjerskim, stworzona w czystym języku PHP (Vanilla PHP z architekturą MVC-like) oraz bazą danych MySQL/MariaDB.

## Główne Funkcjonalności

### Dla Klienta:
* Rejestracja konta z walidacją oraz wysyłką potwierdzenia na e-mail, bezpieczne logowanie, obsługa resetowania zapomnianego hasła (token ważny 1 godzinę).
* Inteligentny proces rezerwacji wizyty (Krok po kroku): wybór usługi z filtrowaniem po kategoriach, wybór pracownika, wybór daty w kalendarzu oraz godziny z automatyczną weryfikacją grafiku pracy i zapobieganiem kolizjom.
* Panel klienta: przegląd przyszłych oraz zakończonych/anulowanych wizyt, możliwość samodzielnego odwoływania wizyt oraz edycja danych osobowych i zmiany hasła.

### Dla Pracownika (Fryzjera):
* Podgląd własnego grafiku pracy oraz zaplanowanych wizyt.
* Zmiana statusów rezerwacji (np. potwierdzenie, zakończenie wizyty).

### Dla Administratora:
* Dashboard ze statystykami i podglądem kluczowych wskaźników salonu.
* Zaawansowany widok kalendarza dziennego dla wszystkich lub wybranego fryzjera.
* Pełne zarządzanie zasobami: kategorie, usługi, pracownicy, harmonogramy godzin pracy, użytkownicy oraz rezerwacje.

## Architektura i Struktura Projektu

# System Rezerwacji Wizyt - Salon Fryzjerski (Aura Fryzur)

Kompleksowa aplikacja webowa do zarządzania rezerwacjami wizyt w salonie fryzjerskim, stworzona w czystym języku PHP (Vanilla PHP z architekturą MVC-like) oraz bazą danych MySQL/MariaDB.

## Główne Funkcjonalności

### Dla Klienta:
* Rejestracja konta z walidacją oraz wysyłką potwierdzenia na e-mail, bezpieczne logowanie, obsługa resetowania zapomnianego hasła (token ważny 1 godzinę).
* Inteligentny proces rezerwacji wizyty (Krok po kroku): wybór usługi z filtrowaniem po kategoriach, wybór pracownika, wybór daty w kalendarzu oraz godziny z automatyczną weryfikacją grafiku pracy i zapobieganiem kolizjom.
* Panel klienta: przegląd przyszłych oraz zakończonych/anulowanych wizyt, możliwość samodzielnego odwoływania wizyt oraz edycja danych osobowych i zmiany hasła.

### Dla Pracownika (Fryzjera):
* Podgląd własnego grafiku pracy oraz zaplanowanych wizyt.
* Zmiana statusów rezerwacji (np. potwierdzenie, zakończenie wizyty).

### Dla Administratora:
* Dashboard ze statystykami i podglądem kluczowych wskaźników salonu.
* Zaawansowany widok kalendarza dziennego dla wszystkich lub wybranego fryzjera.
* Pełne zarządzanie zasobami: kategorie, usługi, pracownicy, harmonogramy godzin pracy, użytkownicy oraz rezerwacje.

## Architektura i Struktura Projektu

```text
/
├── database/
│   └── database.sql            # Skrypt inicjalizujący bazę danych i dane testowe
├── public/
│   ├── css/
│   │   └── style.css           # Nowoczesny arkusz stylów (Modern UI / Design)
│   ├── js/
│   │   └── confirm.js          # Skrypty interaktywne JavaScript
│   ├── includes/
│   │   ├── app.php             # Główny plik konfiguracyjny (sesje, PDO, e-maile)
│   │   ├── admin_helpers.php   # Funkcje pomocnicze panelu administratora
│   │   └── functions.php       # Globalne funkcje pomocnicze
│   ├── index.php               # Strona główna
│   ├── services.php            # Publiczna lista ofert i usług
│   ├── booking.php             # Kreator rezerwacji wizyt
│   ├── login.php / register.php# Logowanie i rejestracja
│   ├── forgot_password.php     # Odzyskiwanie dostępu
│   ├── reset_password.php      # Ustawianie nowego hasła
│   ├── client.php              # Panel klienta
│   ├── employee.php            # Panel pracownika
│   └── admin.php               # Panel administratora
└── README.md
```


## Bezpieczeństwo
* Ochrona przed atakami CSRF za pomocą tokenów w formularzach POST.
* Bezpieczne haszowanie haseł za pomocą funkcji `password_hash()` (algorytm bcrypt) oraz weryfikacja przez `password_verify()`.
* Ochrona przed SQL Injection dzięki sparametryzowanym zapytaniom PDO.
* Ochrona przed enumeracją użytkowników na stronach logowania i odzyskiwania hasła.
* Rygorystyczna kontrola dostępu po stronie serwera zależna od ról użytkowników (`client`, `employee`, `admin`).

## Technologie
* Backend: PHP 8+ (wzorzec proceduralno-modułowy, PDO)
* Baza danych: MySQL / MariaDB (silnik InnoDB, pełne relacje kluczy obcych)
* Frontend: HTML5, CSS3 (Flexbox, Grid, Responsive Design), JavaScript (Vanilla)
* Serwer lokalny: XAMPP / WAMP / InfinityFree (Hosting produkcyjny)

## Dane Testowe do Logowania

Po zaimportowaniu pliku `database/database.sql` do bazy danych, możesz skorzystać z następujących kont testowych:

| Rola | Adres E-mail | Hasło |
| :--- | :--- | :--- |
| **Administrator** | `admin@salon.pl` | `haslo123` |
| **Pracownik** | `marta.fryzjer@salon.pl` | `haslo123` |
| **Klient** | `julia.klient@example.com` | `haslo123` |
