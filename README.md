# Dokumentacja Systemu Rezerwacji Wizyt — Aura Fryzur

## 1. Wprowadzenie i Przegląd Systemu (Overview)

**Aura Fryzur** to aplikacja webowa służąca do kompleksowej obsługi i automatyzacji rezerwacji wizyt w salonie fryzjerskim. System eliminuje problem ręcznego prowadzenia kalendarza, zapobiega nakładaniu się terminów oraz udostępnia dedykowane panele dla klientów, pracowników oraz administratora salonu.

* **Cel systemu:** Usprawnienie procesu umawiania wizyt online, centralizacja bazy usług i grafików pracy oraz zapewnienie bezpiecznego dostępu do danych dla poszczególnych grup użytkowników.
* **Grupy odbiorców (Role):**
  * **Klient (`client`):** Osoba rezerwująca wizytę i zarządzająca własnym profilem.
  * **Pracownik (`employee`):** Fryzjer przeglądający swój grafik i aktualizujący statusy wizyt.
  * **Administrator (`admin`):** Właściciel lub menedżer zarządzający ofertą, zespołem, grafikami i wszystkimi rezerwacjami.

---

## 2. Dokumentacja Systemowa i Architektura

### 2.1. Stos Technologiczny
* **Backend:** PHP 8+ (architektura proceduralno-modułowa z wykorzystaniem biblioteki PDO).
* **Baza danych:** MySQL / MariaDB (silnik `InnoDB`, więzy integralności i klucze obce).
* **Frontend:** HTML5, CSS3 (Grid, Flexbox, RWD), JavaScript (Vanilla JS).
* **Środowisko uruchomieniowe:** Apache / Nginx (lokalnie XAMPP/WAMP, produkcyjnie hosting InfinityFree).

### 2.2. Struktura Katalogów Projektu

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

### 2.3. Schemat Relacyjnej Bazy Danych
System opiera się na 8 kluczowych tabelach połączonych relacjami kluczy obcych:

| Nazwa tabeli | Przeznaczenie | Kluczowe pola i relacje |
| :--- | :--- | :--- |
| `users` | Konta wszystkich użytkowników systemu | `id`, `email`, `password_hash`, `role` (`client`, `employee`, `admin`), `is_active` |
| `service_categories` | Kategorie grupujące usługi fryzjerskie | `id`, `name`, `description` |
| `services` | Szczegółowa oferta zabiegów | `id`, `category_id` (FK), `name`, `duration_minutes`, `price` |
| `employees` | Profile fryzjerów powiązane z kontami | `id`, `user_id` (FK 1:1 z `users`), `bio`, `specialization` |
| `employee_services` | Przypisanie usług do konkretnych fryzjerów | `employee_id` (FK), `service_id` (FK) — relacja N:M |
| `employee_availability` | Tygodniowy grafik pracy pracowników | `id`, `employee_id` (FK), `day_of_week` (1–7), `start_time`, `end_time` |
| `reservations` | Rejestr wszystkich umówionych wizyt | `id`, `client_id` (FK), `employee_id` (FK), `service_id` (FK), `date`, `start_time`, `end_time`, `status` |
| `password_resets` | Tymczasowe tokeny do zmiany hasła | `id`, `email`, `token`, `expires_at` (ważność: 60 minut) |

---

## 3. Wyjaśnienia Logiki Biznesowej i Bezpieczeństwa (Explanations)

### 3.1. Algorytm Weryfikacji Dostępności (`booking.php`)
Proces tworzenia rezerwacji eliminuje błędy ludzkie poprzez trzyetapową walidację po stronie serwera:
1. **Weryfikacja daty:** System blokuje możliwość wyboru daty oraz godziny z przeszłości.
2. **Sprawdzenie grafiku pracy:** Algorytm odczytuje z tabeli `employee_availability` godziny pracy wybranego fryzjera dla danego dnia tygodnia i weryfikuje, czy wizyta mieści się w jego zmianie (uwzględniając czas trwania usługi `duration_minutes`).
3. **Detekcja kolizji:** Zapytanie SQL sprawdza, czy dla danego pracownika w wybranym dniu nie istnieje inna aktywna rezerwacja (`pending` lub `confirmed`), której przedział czasowy nakłada się na nowy termin.

### 3.2. Standardy Bezpieczeństwa
* **Ochrona przed CSRF:** Każdy formularz przesyłany metodą `POST` zawiera unikalny token sesyjny weryfikowany przed zapisem danych.
* **Bezpieczne uwierzytelnianie:** Hasła są szyfrowane funkcją `password_hash()` (algorytm `bcrypt`) i weryfikowane przez `password_verify()`.
* **Ochrona przed SQL Injection:** Wszystkie zapytania do bazy danych wykorzystują przygotowane instrukcje (`PDO Prepared Statements`).
* **Ochrona przed enumeracją kont:** Formularze logowania oraz odzyskiwania hasła zwracają ujednolicone komunikaty, nie ujawniając, czy podany adres e-mail istnieje w bazie.
* **Autoryzacja RBAC (Role-Based Access Control):** Dostęp do podstron `client.php`, `employee.php` i `admin.php` jest rygorystycznie weryfikowany na poziomie sesji PHP.

---

## 4. Dokumentacja Procesowa i Wdrożeniowa (How-To Guides)

### 4.1. Instrukcja Instalacji i Konfiguracji
1. **Pobranie plików:** Sklonuj repozytorium projektu na serwer lokalny lub produkcyjny:

       git clone https://github.com/TwojaNazwaUzytkownika/TwojeRepozytorium.git

2. **Import bazy danych:** Utwórz bazę danych w panelu MySQL/phpMyAdmin (kodowanie `utf8mb4_unicode_ci`), a następnie zaimportuj plik `database/database.sql`.
3. **Konfiguracja połączenia:** Uzupełnij dane dostępowe do bazy w pliku `public/includes/config.php`:

       <?php
       return [
           'host'    => 'sql107.infinityfree.com',
           'name'    => 'if0_43630771_aurafryzur',
           'user'    => 'if0_43630771',
           'pass'    => 'aYgwMrzcoelb',
           'charset' => 'utf8mb4'
       ];

4. **Ustawienie katalogu głównego:** Skieruj domenę lub serwer lokalny (Document Root) bezpośrednio na folder `/public`.

### 4.2. Środowisko Testowe i Konta Startowe
Po zaimportowaniu pliku `database.sql` system udostępnia gotowe konta do weryfikacji poszczególnych uprawnień:

| Rola | Login (E-mail) | Hasło | Zakres uprawnień testowych |
| :--- | :--- | :--- | :--- |
| **Administrator** | `admin@salon.pl` | `haslo123` | Pełny dostęp do statystyk, kalendarza, edycji usług, pracowników i kont |
| **Pracownik** | `marta.fryzjer@salon.pl` | `haslo123` | Podgląd własnego grafiku oraz zmiana statusów przypisanych wizyt |
| **Klient** | `julia.klient@example.com` | `haslo123` | Rezerwacja nowych terminów, podgląd historii oraz odwoływanie wizyt |

---

## 5. Podręcznik Użytkownika (User Guides & Tutorials)

### 5.1. Scenariusz dla Klienta: Rezerwacja i zarządzanie wizytą
1. **Rejestracja i logowanie:** Załóż konto w zakładce *Rejestracja* (system wyśle powiadomienie e-mail z potwierdzeniem) i zaloguj się do panelu.
2. **Wybór parametrów wizyty:** Przejdź do sekcji *Rezerwacja*, wybierz kategorię i konkretną usługę, a następnie wskaż preferowanego fryzjera.
3. **Wybór terminu:** Wskaż dzień w kalendarzu — system wyświetli wyłącznie wolne sloty godzinowe dopasowane do grafiku fryzjera. Zatwierdź rezerwację.
4. **Zarządzanie wizytami:** W zakładce *Panel Klienta* możesz sprawdzić status nadchodzącej wizyty, anulować ją z odpowiednim wyprzedzeniem lub zaktualizować swoje hasło.

### 5.2. Scenariusz dla Pracownika: Obsługa dnia pracy
1. Po zalogowaniu na konto pracownika wyświetlany jest harmonogram przypisanych wizyt.
2. Po wykonaniu usługi lub potwierdzeniu obecności klienta fryzjer zmienia status rezerwacji z `pending` (oczekująca) na `confirmed` (potwierdzona) lub `completed` (zakończona).

### 5.3. Scenariusz dla Administratora: Zarządzanie salonem
1. **Kalendarz dzienny:** W module `admin_calendar.php` administrator może filtrować obłożenie całego salonu lub pojedynczego pracownika w wybranym dniu.
2. **Konfiguracja oferty i zespołu:** Moduły `admin_services.php` oraz `admin_employees.php` pozwalają na dodawanie nowych zabiegów, zmianę cen, modyfikację godzin pracy fryzjerów oraz zarządzanie aktywnością kont użytkowników.
