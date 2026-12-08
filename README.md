# GymStats (Wykresix)

GymStats to aplikacja do zapisywania treningów i śledzenia postępów. Kod działa w Symfony i używa bazy SQLite.

## Uruchomienie lokalne

Obecny zestaw zależności wymaga PHP 8.4.1 lub nowszego, rozszerzeń `pdo_sqlite`, `intl`, `ctype` i `iconv`, a także Composera, Node.js i npm.

1. Skopiuj wzór konfiguracji i wygeneruj lokalny sekret.

   ```sh
   cp -n .env.local.example .env.local
   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
   ```

   Wpisz wygenerowaną wartość przy `APP_SECRET` w `.env.local`. Plik jest ignorowany przez Git. Możesz w nim zmienić tryb, adres aplikacji i położenie bazy. W produkcji przekaż ustawienia przez zmienne środowiskowe, w tym `APP_ENV=prod` i `APP_DEBUG=0`.

2. Zainstaluj zależności.

   ```sh
   composer install
   npm ci
   ```

3. Utwórz lub zaktualizuj bazę skonfigurowaną w `.env.local`, uzupełnij katalog ćwiczeń i uruchom aplikację.

   ```sh
   php bin/console doctrine:migrations:migrate
   php bin/console app:seed-exercises
   php -S 127.0.0.1:8000 -t public public/index.php
   ```

   Otwórz [stronę główną](http://127.0.0.1:8000/). W środowisku deweloperskim możesz też otworzyć [wykres na przykładowych danych](http://127.0.0.1:8000/demo/wykres). Nową bazę z katalogiem możesz utworzyć poleceniem `sqlite3 -bail var/data.db < database/install.sql` uruchomionym z katalogu projektu.

## Testy

```sh
php bin/phpunit
npm run lint
```
