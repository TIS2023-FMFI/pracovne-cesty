# Zálohovanie

Dva skripty pre server, na ktorom aplikácia beží. Spúšťa ich vlastník aplikácie (na Kempeleni
používateľ `cesty`). Práva roota netreba.

| Skript | Kedy | Čo uloží |
|---|---|---|
| `backup-nightly.sh` | každú noc z cronu | databázy `cesty` a `dochadzka`, prílohy |
| `backup-before-deploy.sh` | ručne, ako prvý krok nasadenia | databázu `cesty`, nasadený commit, ručné úpravy na serveri, `.env`, `composer.lock` |

Zálohy sa ukladajú do `~/backups`. Priečinok má práva `700`, takže ho môže čítať len vlastník:

```
~/backups/daily/2026-11-15/   cesty.sql.gz  dochadzka.sql.gz  uploads/
~/backups/weekly/…            (nedeľné zálohy; 8 posledných)
~/backups/monthly/…           (zálohy z 1. dňa v mesiaci; 12 posledných)
~/backups/databases-only/…    (noci, keď sa nepodarilo skopírovať prílohy; 14 posledných)
~/backups/deploy/2026-11-20-101500-1a2b3c4/   cesty.sql.gz  commit  git-status  local-changes.diff
                                              untracked.tar.gz  env  composer.lock   (10 posledných)
```

Denných záloh sa drží 14. Prílohy, ktoré sa medzi dvoma dňami nezmenili, sú pevné odkazy
na súbor z predošlej zálohy, takže nezaberajú miesto znova. Každý výpis databázy sa po vytvorení
skontroluje. Ak je neúplný, skript skončí chybou.

Ak sa nepodarí skopírovať prílohy, skript skončí chybou, ale hotové výpisy databáz nechá
v `~/backups/databases-only/<dátum>/`. Medzi úplné zálohy sa taká noc nepočíta.

Priečinky príloh vytvára web (na Kempeleni `webcesty`), zálohu spúšťa `cesty`. Zálohu preto umožňuje právo
skupiny na čítanie, ktoré novým priečinkom dáva `config/filesystems.php` (disk `uploads`).

**Zálohy ležia na tom istom serveri.** Chránia pred chybou aplikácie alebo nasadenia, nie pred stratou
servera. Kópiu mimo servera musia zabezpečiť správcovia servera, napríklad tak, že zahrnú `~/backups`
do svojich záloh.

## Nastavenie (raz)

1. Prihlasovacie údaje k databáze. Heslo sa zoberie z `.env` a na obrazovke sa neukáže:
   ```bash
   cd /var/www/cesty/pracovne-cesty/src
   umask 077
   printf '[client]\nuser=%s\npassword="%s"\n' \
       "$(grep '^DB_USERNAME=' .env | cut -d= -f2-)" \
       "$(grep '^DB_PASSWORD=' .env | cut -d= -f2- | sed 's/^"//;s/"$//')" > ~/.my.cnf
   mysql -e 'SELECT 1'    # musí vypísať 1
   ```
   Ten istý účet musí vedieť čítať aj databázu `dochadzka`. Na Kempeleni to tak je,
   `PRITOMNOST_DB_USERNAME` je tiež `cesty`. Ak by to tak nebolo, nastav v cron riadku `DATABASES="cesty"`.
   Súbor `~/.my.cnf` používajú aj príkazy `mysql` nižšie, preto v nich netreba zadávať heslo.
2. Prvá záloha ručne. Ak prebehne v poriadku, nevypíše nič:
   ```bash
   bash /var/www/cesty/pracovne-cesty/src/deploy/backup-nightly.sh && ls -la ~/backups/daily/*
   ```
3. Cron (`crontab -e`). Ak záloha zlyhá, cron pošle chybový výstup e-mailom na adresu v `MAILTO`:
   ```
   MAILTO=<adresa správcu aplikácie>
   30 2 * * * bash /var/www/cesty/pracovne-cesty/src/deploy/backup-nightly.sh
   ```

Nastavenia sa dajú zmeniť premennými prostredia, napríklad `DATABASES="cesty"` alebo `KEEP_DAILY=30`.
Všetky sú opísané na začiatku skriptov.

## Pred nasadením

```bash
bash /var/www/cesty/pracovne-cesty/src/deploy/backup-before-deploy.sh
```
Skript vypíše priečinok so zálohou. Zapíš si ho, kým nasadenie nedokončíš.

## Návrat k predošlej verzii

Priečinok zálohy pred nasadením označuje nižšie `$B`.

```bash
cd /var/www/cesty/pracovne-cesty
git stash push --include-untracked -m "pred navratom"   # odloží, čo na serveri ostalo neskomitnuté
git checkout --detach "$(cat "$B/commit")"
git apply "$B/local-changes.diff"                       # ručné úpravy, ktoré na serveri boli pred nasadením
tar -xzf "$B/untracked.tar.gz"                          # nové súbory, ktoré tam boli
cp "$B/composer.lock" src/composer.lock && (cd src && composer install --no-dev --optimize-autoloader)
cp "$B/env" src/.env
(cd src && php artisan optimize:clear)
```

Aplikácia potom beží z konkrétneho commitu, nie z vetvy. Pri ďalšom nasadení sa na vetvu vrátiš takto:
`git checkout -- . && git clean -fd src/ --exclude=.env && git switch main && git pull`.
Predtým však spusti zálohu pred nasadením, aby sa ručné úpravy nestratili.

Databázu obnov **len vtedy, ak zlyhala migrácia** alebo ak nová verzia poškodila údaje. Doterajšie
migrácie len pridávajú stĺpce, takže predošlá verzia aplikácie s nimi funguje. Pri obnove sa stratí
všetko, čo ľudia zadali od zálohy:
```bash
zcat "$B/cesty.sql.gz" | mysql cesty
```

Obnova jednej prílohy alebo databázy z nočnej zálohy:
```bash
cp ~/backups/daily/<dátum>/uploads/<súbor> /var/www/cesty/pracovne-cesty/src/storage/app/user_uploads/
zcat ~/backups/daily/<dátum>/cesty.sql.gz | mysql cesty
```

## Testy

```bash
cd src && ./vendor/bin/sail exec laravel.test bash deploy/tests/backup-test.sh
```
Testy pracujú v dočasnom priečinku a z databázy `cesty` vo vývojovom kontajneri len čítajú.
